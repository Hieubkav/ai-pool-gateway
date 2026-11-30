import { getDefaultApiUrl } from "./api-base";

export interface UploadMediaParams {
  files: File[];
  apiUrl?: string;
  widgetId?: string;
  customerId?: string;
  authToken?: string;
  signal?: AbortSignal;
}

function cleanUrl(apiUrl: string) {
  return apiUrl.replace(/\/+$/, "");
}

/**
 * Trích xuất URL đơn lẻ từ chuỗi hoặc đối tượng
 */
function extractSingleUrl(item: unknown, baseUrl: string): string | null {
  if (typeof item === "string" && item.trim()) {
    const trimmed = item.trim();
    if (
      trimmed.startsWith("http://") ||
      trimmed.startsWith("https://") ||
      trimmed.startsWith("blob:") ||
      trimmed.startsWith("data:")
    ) {
      return trimmed;
    }
    const origin = new URL(baseUrl).origin;
    return `${origin}/${trimmed.replace(/^\/+/, "")}`;
  }

  if (item && typeof item === "object") {
    const obj = item as Record<string, unknown>;
    const target =
      obj.data && typeof obj.data === "object" && !Array.isArray(obj.data)
        ? (obj.data as Record<string, unknown>)
        : obj;

    const candidate =
      target.url ??
      target.link ??
      target.fileUrl ??
      target.imageUrl ??
      target.mediaUrl ??
      target.secure_url ??
      target.path ??
      obj.url ??
      obj.link ??
      obj.fileUrl;

    if (typeof candidate === "string" && candidate.trim()) {
      const urlStr = candidate.trim();
      if (
        urlStr.startsWith("http://") ||
        urlStr.startsWith("https://") ||
        urlStr.startsWith("blob:") ||
        urlStr.startsWith("data:")
      ) {
        return urlStr;
      }
      const origin = new URL(baseUrl).origin;
      return `${origin}/${urlStr.replace(/^\/+/, "")}`;
    }
  }

  return null;
}

/**
 * Phân tích và trích xuất danh sách đường dẫn URL ảnh từ dữ liệu trả về của API
 */
export function extractMediaUrls(data: unknown, baseUrl: string): string[] {
  if (Array.isArray(data)) {
    return data
      .map((item) => extractSingleUrl(item, baseUrl))
      .filter((u): u is string => Boolean(u));
  }

  if (data && typeof data === "object") {
    const obj = data as Record<string, unknown>;
    const list =
      (Array.isArray(obj.data) ? obj.data : null) ??
      (Array.isArray(obj.files) ? obj.files : null) ??
      (Array.isArray(obj.urls) ? obj.urls : null) ??
      (Array.isArray(obj.items) ? obj.items : null);

    if (list) {
      return list
        .map((item) => extractSingleUrl(item, baseUrl))
        .filter((u): u is string => Boolean(u));
    }

    const single = extractSingleUrl(data, baseUrl);
    if (single) return [single];
  }

  return [];
}

/**
 * Tải danh sách tệp hình ảnh/media lên server CRM qua endpoint https://crm-api.satek.vn/v1/media
 * @param params UploadMediaParams
 * @returns Danh sách đường dẫn URL hình ảnh trả về từ server
 */

export async function uploadMedia({
  files,
  apiUrl,
  widgetId,
  signal,
  authToken,
}: UploadMediaParams): Promise<string[]> {
  if (!files || files.length === 0) return [];

  const uploadUrl = `${cleanUrl(apiUrl || getDefaultApiUrl(widgetId))}/media`;

  const formData = new FormData();
  files.forEach((file, index) => {
    formData.append(`files[${index}]`, file);
  });

  const headers: Record<string, string> = {};
  if (widgetId) headers["X-Widget-ID"] = widgetId;
  if (authToken) headers["Authorization"] = `Bearer ${authToken}`;

  const response = await fetch(uploadUrl, {
    method: "POST",
    headers,
    body: formData,
    signal,
  });

  if (!response.ok) {
    let errorDetail = "";
    try {
      const errJson = await response.json();
      errorDetail = errJson.message || JSON.stringify(errJson);
    } catch {
      // Không đọc được body lỗi
    }
    throw new Error(
      `Tải tệp lên thất bại (HTTP ${response.status}): ${errorDetail || response.statusText}`,
    );
  }

  const result = await response.json();
  const urls = extractMediaUrls(result, uploadUrl);
  if (urls.length === 0) {
    throw new Error(
      "Không thể trích xuất đường dẫn URL tệp từ phản hồi của API.",
    );
  }
  return urls;
}
