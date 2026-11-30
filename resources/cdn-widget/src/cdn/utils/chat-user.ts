import type { ChatData, ChatMessage, ChatUser } from "../types/widget.types";

/**
 * Chuẩn hoá giá trị avatar trả về từ BE (string URL, data URI hoặc object `{ url }`).
 */
export function resolveAvatarUrl(avatar: unknown): string | undefined {
  if (typeof avatar === "string") {
    const trimmed = avatar.trim();
    return trimmed || undefined;
  }
  if (avatar && typeof avatar === "object" && "url" in avatar) {
    const url = (avatar as { url?: unknown }).url;
    return typeof url === "string" && url.trim() ? url.trim() : undefined;
  }
  return undefined;
}

/**
 * Giải nén dữ liệu User từ dạng Fractal `{ data: User }` hoặc object trực tiếp.
 */
export function normalizeChatUser(raw: unknown): ChatUser | null {
  if (!raw || typeof raw !== "object") return null;
  const unwrapped =
    "data" in raw &&
    raw.data &&
    typeof raw.data === "object" &&
    !Array.isArray(raw.data)
      ? (raw.data as Record<string, unknown>)
      : (raw as Record<string, unknown>);

  const rawName =
    typeof unwrapped.name === "string" ? unwrapped.name.trim() : "";
  const avatar = resolveAvatarUrl(unwrapped.avatar);
  const id =
    typeof unwrapped.id === "number" || typeof unwrapped.id === "string"
      ? unwrapped.id
      : undefined;

  if (!rawName && !avatar && id === undefined) {
    return null;
  }

  return {
    ...(id !== undefined ? { id } : {}),
    name: rawName,
    ...(avatar ? { avatar } : {}),
  };
}

export function extractChatTakeoverUser(
  chatData?: ChatData | null,
): ChatUser | null {
  if (!chatData) return null;
  const user = normalizeChatUser(chatData.user);
  if (!user) return null;
  if (user.id === undefined && chatData.user_id != null) {
    return { ...user, id: chatData.user_id };
  }
  return user;
}

export function resolveMessageStaff(
  msg: ChatMessage,
  usersById?: Record<string, ChatUser>,
  assignedUser?: ChatUser | null,
): ChatUser | null {
  const fromMessage = normalizeChatUser(msg.user);
  if (fromMessage) return fromMessage;

  if (msg.user_id != null) {
    const key = String(msg.user_id);
    const cached = usersById?.[key];
    if (cached) return cached;
    if (assignedUser?.id != null && String(assignedUser.id) === key) {
      return assignedUser;
    }
  }

  return null;
}
