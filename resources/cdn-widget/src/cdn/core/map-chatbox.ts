import type { WidgetConfig, WidgetPosition } from "../types/widget.types";
import { fetchChatboxConfig } from "../service/chat-api";
import { getDefaultApiUrl } from "../service/api-base";

const AUTO_OPEN_DELAY_MS = 5000;
const MS_PER_SECOND = 1000;
const MIN_AUTO_RESUME_MINUTES = 1;
const DEFAULT_AUTO_RESUME_MINUTES = 5;
const DEFAULT_STAFF_LABEL = "Nhân viên tư vấn";
const DEFAULT_AI_ERROR_MESSAGE =
  "Hiện trợ lý AI chưa trả lời được. Bạn vui lòng để lại số điện thoại, nhân viên sẽ liên hệ lại.";

const APPEARANCE_KEYS = [
  "title",
  "subtitle",
  "greeting",
  "placeholder",
  "primaryColor",
  "secondaryColor",
  "headerColor",
  "position",
  "botAvatar",
  "suggestions",
  "autoOpenDelay",
  "zalo",
  "messenger",
  "tooltipText",
  "tooltipDelay",
] as const satisfies readonly (keyof WidgetConfig)[];

export function needsRemoteConfig(config: WidgetConfig): boolean {
  if (!config.code?.trim()) return false;
  return APPEARANCE_KEYS.every((key) => config[key] == null);
}

function asString(value: unknown): string | undefined {
  return typeof value === "string" ? value.trim() : undefined;
}

function asNumber(value: unknown): number | undefined {
  return typeof value === "number" && Number.isFinite(value)
    ? value
    : undefined;
}

type TRealtime = {
  namespace: string;
  token: string;
};
export function mapChatboxToWidgetConfig(
  chatbox: unknown,
  seed: WidgetConfig,
): WidgetConfig {
  const raw =
    chatbox && typeof chatbox === "object" && !Array.isArray(chatbox)
      ? (chatbox as Record<string, unknown>)
      : {};
  const code = seed.code?.trim() ?? "";
  const isLeft = asString(raw.position) === "bottom_left";
  const position: WidgetPosition = isLeft ? "bottom-left" : "bottom-right";
  const autoResumeBotMinutes = asNumber(raw.autoResumeBotMinutes);
  return {
    ...seed,
    apiUrl: seed.apiUrl || getDefaultApiUrl(code),
    widgetId: seed.widgetId || `satek-website-${code}`,
    code,
    title: asString(raw.assistantName) ?? seed.title,
    primaryColor: asString(raw.brandColor) ?? seed.primaryColor,
    secondaryColor: asString(raw.secondaryColor) ?? seed.secondaryColor,
    headerColor: asString(raw.headerColor) ?? seed.headerColor,
    position,
    botAvatar: asString(raw.avatarUrl) ?? seed.botAvatar,
    greeting: asString(raw.welcomeMessage) ?? seed.greeting,
    subtitle: asString(raw.subtitle) ?? seed.subtitle,
    placeholder: asString(raw.inputPlaceholder) ?? seed.placeholder,
    autoOpenDelay: raw.autoOpenAfter5s === true ? AUTO_OPEN_DELAY_MS : 0,
    bottom: asNumber(raw.bottom) ?? seed.bottom,
    ...(isLeft
      ? { left: asNumber(raw.left) ?? seed.left }
      : { right: asNumber(raw.right) ?? seed.right }),
    tooltipText: asString(raw.tooltipText) ?? seed.tooltipText,
    tooltipDelay: (asNumber(raw.tooltipDelaySeconds) ?? 10) * MS_PER_SECOND,
    suggestions: Array.isArray(raw.suggestions)
      ? raw.suggestions
          .filter((item): item is string => typeof item === "string")
          .map((item) => item.trim())
          .filter(Boolean)
      : seed.suggestions,
    persistSession: raw.persistSession !== false,
    zalo: asString(raw.zalo) ?? seed.zalo,
    messenger: asString(raw.messenger) ?? seed.messenger,
    aiErrorBehavior:
      raw.aiErrorBehavior === "message" || raw.aiErrorBehavior === "phone"
        ? raw.aiErrorBehavior
        : (seed.aiErrorBehavior ?? "phone"),
    aiErrorMessage:
      asString(raw.aiErrorMessage) ||
      seed.aiErrorMessage ||
      DEFAULT_AI_ERROR_MESSAGE,
    showSearch: raw.showSearch === true,
    autoResumeBot: raw.autoResumeBot === true,
    autoResumeBotMinutes:
      autoResumeBotMinutes !== undefined &&
      Number.isInteger(autoResumeBotMinutes) &&
      autoResumeBotMinutes >= MIN_AUTO_RESUME_MINUTES
        ? autoResumeBotMinutes
        : DEFAULT_AUTO_RESUME_MINUTES,
    showSenderLabels: raw.showSenderLabels !== false,
    staffLabel:
      asString(raw.staffLabel) || seed.staffLabel || DEFAULT_STAFF_LABEL,
    realtimeNameSpace:
      seed.realtimeNameSpace || (raw.realtime as TRealtime)?.namespace,
    realtimeToken: seed.realtimeToken || (raw.realtime as TRealtime)?.token,
    deferBotToRealtime: seed.deferBotToRealtime,
  };
}

export async function resolveWidgetConfig(
  config: WidgetConfig,
): Promise<WidgetConfig> {
  if (!needsRemoteConfig(config)) return config;
  try {
    const chatbox = await fetchChatboxConfig({
      apiUrl: config.apiUrl,
      code: config.code!,
    });
    return mapChatboxToWidgetConfig(chatbox, config);
  } catch (error) {
    console.warn(
      "[AIChatWidget] Không thể tải cấu hình từ xa, sử dụng cấu hình mặc định:",
      error,
    );
    return mapChatboxToWidgetConfig({}, config);
  }
}
