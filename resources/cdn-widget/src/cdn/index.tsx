import type { WidgetConfig, AIChatWidgetAPI } from "./types/widget.types";
import {
  openWidget,
  closeWidget,
  toggleWidget,
  destroyAllWidgets,
  getInstance,
} from "./core/lifecycle";
import { autoBootstrap, startWidget } from "./core/bootstrap";

const VERSION = "1.0.0";

const AIChatWidget: AIChatWidgetAPI = {
  version: VERSION,
  init: (config: WidgetConfig) => startWidget(config),
  mount: (container, config) =>
    startWidget({ ...config, mode: "inline", container }),
  open: (widgetId?: string) => openWidget(widgetId),
  close: (widgetId?: string) => closeWidget(widgetId),
  toggle: (widgetId?: string) => toggleWidget(widgetId),
  destroy: () => destroyAllWidgets(),
  getInstance: (widgetId?: string) => getInstance(widgetId),
};

// Expose global window API and self-referencing aliases
(AIChatWidget as unknown as Record<string, unknown>).AIChatWidget =
  AIChatWidget;
(AIChatWidget as unknown as Record<string, unknown>).default = AIChatWidget;

if (typeof window !== "undefined") {
  window.AIChatWidget = AIChatWidget;
}

autoBootstrap();

export default AIChatWidget;
