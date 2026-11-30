export type WidgetPosition = "bottom-right" | "bottom-left";
export type WidgetTheme = "light" | "dark" | "auto";

export interface WidgetConfig {
  widgetId?: string;
  /**
   * 'floating' (mặc định): nút tròn + cửa sổ nổi góc màn hình.
   * 'inline': chỉ render MessageList + ChatInput vào `container` của web nhúng.
   */
  mode?: "floating" | "inline";
  /** Phần tử hoặc CSS selector để gắn khung chat (bắt buộc khi mode = 'inline') */
  container?: string | HTMLElement;
  /** Mã khách hàng / user / conversation do web nhúng truyền vào để tải lịch sử chat */
  code?: string;
  /** Mã chat */
  chatId?: number;
  role?: "user" | "system";
  authToken?: string;
  /** Token (tuỳ chọn) gửi kèm header Authorization khi gọi backend */
  apiUrl?: string;
  title?: string;
  subtitle?: string;
  greeting?: string;
  placeholder?: string;
  primaryColor?: string;
  secondaryColor?: string;
  /** Màu thanh header khi mở khung chat. */
  headerColor?: string;
  position?: WidgetPosition;
  theme?: WidgetTheme;
  botAvatar?: string;
  userAvatar?: string;
  suggestions?: string[];
  autoOpenDelay?: number;
  persistSession?: boolean;
  zalo?: string;
  messenger?: string;
  /** `message`: hiện tin. `phone`: hiện tin và chuyển ô nhập sang SĐT. */
  aiErrorBehavior?: "message" | "phone";
  /** Tin hệ thống local khi POST bot-reply lỗi (417) hoặc rỗng. */
  aiErrorMessage?: string;
  /**
   * Hiện ô tìm tin nhắn trên widget khách.
   * `role: 'system'` (inbox nhân viên) luôn bật, bỏ qua cờ này.
   */
  showSearch?: boolean;
  /** Sau khi nhân viên tiếp quản, bật lại bot nếu không trả lời trong `autoResumeBotMinutes`. */
  autoResumeBot?: boolean;
  autoResumeBotMinutes?: number;
  /** Hiện nhãn "Trợ lý AI" / nhân viên trên tin hệ thống. Mặc định bật. */
  showSenderLabels?: boolean;
  staffLabel?: string;
  customerName?: string;
  /** Ghi đè khóa ô nhập phía CRM (vd: khóa tức thì khi bấm bật lại bot). */
  locked?: boolean;
  bottom?: number;
  right?: number;
  left?: number;
  zIndex?: number;
  tooltipText?: string;
  tooltipDelay?: number;
  realtimeNameSpace: string;
  realtimeToken: string;
  /** Khi bật, bỏ qua bước POST role=system lên BE để chờ câu trả lời đẩy về qua SRealtime. */
  deferBotToRealtime?: boolean;
}

export type MessageRole = "user" | "system";

export interface ChatUser {
  id?: number | string;
  name: string;
  avatar?: string | null;
}

export type ChatData = {
  bot: boolean;
  id: number;
  object?: "Chat";
  website_id?: number;
  name?: string | null;
  phone?: string | null;
  user_id?: number | null;
  user?: { data: ChatUser | null } | ChatUser | null;
};

export interface ChatMessage {
  role: MessageRole;
  chat_id: number | null;
  content: string;
  created_at: Date;
  files: string[];
  id: number | null;
  token_used?: string | null;
  user_id?: number | null;
  user?: { data: ChatUser | null } | ChatUser | null;
  status?: "sending" | "sent" | "error";
  chat?: {
    data: ChatData;
  };
}

export interface WidgetInstance {
  open: () => void;
  close: () => void;
  toggle: () => void;
  destroy: () => void;
  sendMessage: (text: string, images?: string | string[]) => Promise<void>;
  clearHistory: () => void;
  /** Đổi khách hàng đang chat — khung chat sẽ nạp lại danh sách tin nhắn của khách đó */
  setChatId: (
    chatId: number | string | undefined,
    options?: CustomerOptions,
  ) => void;
  /** Cập nhật khóa/mở khóa ô nhập phía CRM ngay lập tức. */
  setLocked?: (locked?: boolean) => void;
  /** @deprecated Dùng setChatId */
  setCustomer?: (
    customerId: number | string | undefined,
    options?: CustomerOptions,
  ) => void;
  config: WidgetConfig;
}

export interface CustomerOptions {
  /** Ghi đè tiêu đề header (vd: tên khách hàng) */
  title?: string;
  subtitle?: string;
}

export interface AIChatWidgetAPI {
  init: (config: WidgetConfig) => WidgetInstance | Promise<WidgetInstance>;
  /** Rút gọn của init({ ...config, mode: 'inline', container }) */
  mount: (
    container: string | HTMLElement,
    config: Omit<WidgetConfig, "mode" | "container">,
  ) => WidgetInstance | Promise<WidgetInstance>;
  open: () => void;
  close: () => void;
  toggle: () => void;
  destroy: () => void;
  getInstance: (widgetId?: string) => WidgetInstance | undefined;
  version: string;
}

declare global {
  interface Window {
    AIChatWidget?: AIChatWidgetAPI;
  }
}

export interface TPagination {
  count: number;
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
}
