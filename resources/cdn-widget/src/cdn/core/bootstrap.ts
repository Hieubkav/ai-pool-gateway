import type { WidgetConfig, WidgetPosition } from "../types/widget.types";
import { createWidget } from "./create-widget";
import { needsRemoteConfig, resolveWidgetConfig } from "./map-chatbox";
import { getDefaultApiUrl } from "../service/api-base";

export function findCurrentScriptConfig(): WidgetConfig | null {
  if (typeof document === "undefined") return null;

  let script = document.currentScript as HTMLScriptElement | null;

  if (!script) {
    const scripts = document.querySelectorAll<HTMLScriptElement>(
      'script[data-widget-id], script[data-code], script[src*="widget.iife"], script[src*="ai-chat"]',
    );
    if (scripts.length > 0) {
      script = scripts[scripts.length - 1];
    }
  }

  if (!script) {
    return null;
  }

  const ds = script.dataset;
  if (!ds.widgetId && !ds.code) {
    return null;
  }

  const suggestions = ds.suggestions
    ? ds.suggestions
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean)
    : undefined;

  const parsedChatId =
    ds.chatId !== undefined && ds.chatId !== "" ? Number(ds.chatId) : undefined;

  return {
    widgetId: ds.widgetId,
    code: ds.code,
    role: (ds.role as "user" | "system") || "user",
    chatId: parsedChatId && !isNaN(parsedChatId) ? parsedChatId : undefined,
    authToken: ds.authToken,
    apiUrl: ds.apiUrl || getDefaultApiUrl(ds.code),
    title: ds.title,
    subtitle: ds.subtitle,
    primaryColor: ds.primaryColor,
    secondaryColor: ds.secondaryColor,
    headerColor: ds.headerColor,
    position: ds.position ? (ds.position as WidgetPosition) : undefined,
    greeting: ds.greeting,
    placeholder: ds.placeholder,
    botAvatar: ds.botAvatar,
    suggestions,
    autoOpenDelay: ds.autoOpen ? parseInt(ds.autoOpen, 10) : undefined,
    mode: ds.mode === "inline" ? "inline" : "floating",
    container: ds.container,
    zalo: ds.zalo,
    messenger: ds.messenger,
    aiErrorBehavior:
      ds.aiErrorBehavior === "phone" || ds.aiErrorBehavior === "message"
        ? ds.aiErrorBehavior
        : undefined,
    aiErrorMessage: ds.aiErrorMessage,
    showSearch:
      ds.showSearch === undefined || ds.showSearch === ""
        ? undefined
        : ds.showSearch === "true" || ds.showSearch === "1",
    autoResumeBot:
      ds.autoResumeBot === undefined || ds.autoResumeBot === ""
        ? undefined
        : ds.autoResumeBot === "true" || ds.autoResumeBot === "1",
    autoResumeBotMinutes:
      ds.autoResumeBotMinutes !== undefined &&
      ds.autoResumeBotMinutes !== "" &&
      !isNaN(Number(ds.autoResumeBotMinutes))
        ? Number(ds.autoResumeBotMinutes)
        : undefined,
    showSenderLabels:
      ds.showSenderLabels === undefined || ds.showSenderLabels === ""
        ? undefined
        : ds.showSenderLabels === "true" || ds.showSenderLabels === "1",
    staffLabel: ds.staffLabel,
    bottom:
      ds.bottom !== undefined && ds.bottom !== "" && !isNaN(Number(ds.bottom))
        ? Number(ds.bottom)
        : undefined,
    right:
      ds.right !== undefined && ds.right !== "" && !isNaN(Number(ds.right))
        ? Number(ds.right)
        : undefined,
    left:
      ds.left !== undefined && ds.left !== "" && !isNaN(Number(ds.left))
        ? Number(ds.left)
        : undefined,
    zIndex:
      ds.zIndex !== undefined && ds.zIndex !== "" && !isNaN(Number(ds.zIndex))
        ? Number(ds.zIndex)
        : undefined,
    tooltipText: (ds.tooltipText || ds.tooltip) as string | undefined,
    tooltipDelay:
      ds.tooltipDelay && !isNaN(Number(ds.tooltipDelay))
        ? Number(ds.tooltipDelay)
        : undefined,

    realtimeNameSpace: ds.realtimeNameSpace || "",
    realtimeToken: ds.realtimeToken || "",
    deferBotToRealtime:
      ds.deferBot === "true" || ds.deferBot === "1" ? true : undefined,
  };
}

export function startWidget(config: WidgetConfig) {
  if (!needsRemoteConfig(config)) {
    return createWidget(config);
  }
  return resolveWidgetConfig(config).then(createWidget);
}

export function autoBootstrap() {
  const config = findCurrentScriptConfig();
  if (!config) return;

  const start = () => {
    void Promise.resolve(startWidget(config)).catch((error: unknown) => {
      console.error("[AIChatWidget] Failed to start", error);
    });
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", start, { once: true });
  } else {
    start();
  }
}
