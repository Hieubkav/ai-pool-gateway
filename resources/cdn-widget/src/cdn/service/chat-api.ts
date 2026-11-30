import type { ChatMessage, ChatUser, TPagination } from "../types/widget.types";
import { normalizeChatUser } from "../utils/chat-user";
import { getDefaultApiUrl } from "./api-base";

interface SendMessageParams {
  apiUrl?: string;
  widgetId: string;
  chatId?: number;
  code?: string;
  authToken?: string;
  message?: string;
  imageUrl?: string;
  imageUrls?: string[];
  role?: string;
}

export interface ChatApiResponse {
  /** Tin nhắn đã được BE lưu (nếu BE trả về) */
  messageId?: string;
  /** Phản hồi BE trả về ngay (tuỳ chọn — BE có thể xử lý sau) */
  reply?: string;
  suggestions?: string[];
  chatId?: number;
}

function buildHeaders({
  widgetId,
  code,
  authToken,
}: {
  widgetId: string;
  code?: string;
  authToken?: string;
}) {
  const headers: Record<string, string> = {
    Accept: "application/json",
    "Content-Type": "application/json",
    "X-Widget-ID": widgetId,
  };
  if (code) headers["code"] = code;
  if (authToken) headers["Authorization"] = `Bearer ${authToken}`;
  return headers;
}

function cleanUrl(apiUrl: string) {
  return apiUrl.replace(/\/+$/, "");
}

interface FetchHistoryParams {
  apiUrl?: string;
  widgetId: string;
  chatId: number;
  code?: string;
  signal?: AbortSignal;
  authToken?: string;
  page?: number;
  limit?: number;
}

/**
 * Lấy lịch sử tin nhắn của khách hàng từ backend.
 * GET {apiUrl}/shared/chats/{chatId}/messages
 */
export async function fetchChatHistory({
  apiUrl,
  widgetId,
  chatId,
  code,
  authToken,
  signal,
  page,
  limit,
}: FetchHistoryParams): Promise<{
  data: ChatMessage[];
  pagination: TPagination | null;
}> {
  const baseUrl = apiUrl || getDefaultApiUrl(code);
  const pageQuery = page ? `&page=${page}` : "";
  const limitQuery = limit ? `&limit=${limit}` : "";
  const response = await fetch(
    `${cleanUrl(baseUrl)}/shared/chats/${chatId}/messages?include=chat.user,user${pageQuery}${limitQuery}&orderBy=id&sortedBy=desc`,
    {
      method: "GET",
      headers: buildHeaders({ widgetId, code, authToken }),
      signal,
    },
  );
  if (!response.ok) {
    throw new Error(`History HTTP Error: ${response.status}`);
  }
  const data = await response.json();
  const raw: ChatMessage[] = Array.isArray(data?.data)
    ? [...data.data].reverse()
    : [];
  const pagination: TPagination = data?.meta?.pagination;
  if (!Array.isArray(raw))
    return {
      data: [],
      pagination: null,
    };

  return {
    data: raw.map(
      (item) =>
        ({
          ...item,
          status: "sent",
        }) as ChatMessage,
    ),
    pagination,
  };
}

/**
 * Gửi tin nhắn của khách lên backend. Việc xử lý (AI, nhân viên trả lời...) do BE đảm nhận.
 * POST {apiUrl}/chat  body: { widgetId, customerId, message }
 * Ném lỗi nếu request thất bại để UI đánh dấu tin nhắn lỗi.
 */
export async function sendChatMessage({
  apiUrl,
  widgetId,
  chatId = 0,
  code,
  authToken,
  role = "user",
  message,
  imageUrl,
  imageUrls,
}: SendMessageParams): Promise<ChatMessage> {
  const baseUrl = apiUrl || getDefaultApiUrl(code);
  const images =
    imageUrls && imageUrls.length > 0 ? imageUrls : imageUrl ? [imageUrl] : [];

  const response = await fetch(
    `${cleanUrl(baseUrl)}/shared/chats/${chatId}/messages?include=chat.user,user`,
    {
      method: "POST",
      headers: buildHeaders({ widgetId, code, authToken }),
      body: JSON.stringify({
        role: role,
        ...(message ? { content: message } : {}),
        ...(images.length > 0 ? { files: images } : {}),
      }),
    },
  );

  if (!response.ok) {
    throw new Error(`API HTTP Error: ${response.status}`);
  }

  const data = await response.json().catch(() => ({}));
  const d = data?.data ?? {};

  return {
    ...d,
    status: "sent",
  };
}

export async function fetchChatboxConfig({
  apiUrl,
  code,
  chatId,
}: {
  apiUrl?: string;
  code: string;
  chatId?: number;
}): Promise<unknown> {
  const baseUrl = apiUrl || getDefaultApiUrl(code);
  const url = chatId
    ? `${cleanUrl(baseUrl)}/shared/chats/config?chat_id=${chatId}`
    : `${cleanUrl(baseUrl)}/shared/chats/config`;

  const response = await fetch(url, {
    method: "GET",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      code,
    },
  });
  if (!response.ok) {
    throw new Error(`Config HTTP Error: ${response.status}`);
  }
  const json: unknown = await response.json();
  if (json && typeof json === "object" && "data" in json) {
    return (json as { data: unknown }).data;
  }
  return json;
}

const profileCache = new Map<string, ChatUser | null>();

export async function fetchCurrentUserProfile({
  apiUrl = getDefaultApiUrl(),
  authToken,
}: {
  apiUrl?: string;
  authToken: string;
}): Promise<ChatUser | null> {
  const cacheKey = `${cleanUrl(apiUrl)}|${authToken}`;
  if (profileCache.has(cacheKey)) {
    return profileCache.get(cacheKey) ?? null;
  }

  try {
    const response = await fetch(`${cleanUrl(apiUrl)}/profile`, {
      method: "GET",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${authToken}`,
      },
    });
    if (!response.ok) return null;
    const json: unknown = await response.json();
    const user = normalizeChatUser(json);
    profileCache.set(cacheKey, user);
    return user;
  } catch {
    return null;
  }
}
