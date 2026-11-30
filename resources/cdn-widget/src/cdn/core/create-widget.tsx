import { createRoot } from "react-dom/client";
import type { WidgetConfig, WidgetInstance } from "../types/widget.types";
import { ChatWidget, type ChatWidgetHandle } from "../components/ChatWindow";
import { registerInstance, unregisterInstance } from "./lifecycle";
import { loadRealtimeScript } from "../service/realtime-loader";
import cssText from "../styles/widget.css?inline";

export function createWidget(config: WidgetConfig): WidgetInstance {
  // Pre-load realtime SDK ngầm chỉ khi có cấu hình realtime
  if (config.realtimeNameSpace && config.realtimeToken) {
    loadRealtimeScript().catch(() => {});
  }

  const widgetId = config.widgetId || "default";
  const position = config.position || "bottom-right";

  // Check if an instance already exists for this widgetId
  const existingHost = document.getElementById(
    `ai-chat-widget-host-${widgetId}`,
  );
  if (existingHost) {
    existingHost.remove();
  }

  // 1. Create Host Element
  const host = document.createElement("div");
  host.id = `ai-chat-widget-host-${widgetId}`;

  const isInline = config.mode === "inline";
  let parent: HTMLElement = document.body;

  const isLeft = position === "bottom-left";
  const closedZIndex =
    config.zIndex !== undefined && !isNaN(config.zIndex)
      ? String(config.zIndex)
      : "99999";
  const dockedBottom =
    config.bottom !== undefined && !isNaN(config.bottom)
      ? `${config.bottom}px`
      : "20px";
  const dockedRight =
    config.right !== undefined && !isNaN(config.right)
      ? `${config.right}px`
      : isLeft
        ? "auto"
        : "20px";
  const dockedLeft =
    config.left !== undefined && !isNaN(config.left)
      ? `${config.left}px`
      : isLeft
        ? "20px"
        : "auto";

  if (isInline) {
    const target =
      typeof config.container === "string"
        ? document.querySelector<HTMLElement>(config.container)
        : config.container;
    if (!target) {
      throw new Error(
        `[AIChatWidget] Không tìm thấy container cho inline mode: ${String(config.container)}`,
      );
    }
    parent = target;
    // Lấp đầy container của web nhúng
    Object.assign(host.style, {
      display: "block",
      width: "100%",
      height: "100%",
      pointerEvents: "auto",
    });
  } else {
    Object.assign(host.style, {
      position: "fixed",
      bottom: dockedBottom,
      right: dockedRight,
      left: dockedLeft,
      zIndex: closedZIndex,
      margin: "0",
      padding: "0",
      border: "none",
      pointerEvents: "none",
    });
  }

  // 2. Attach Shadow DOM (open mode for complete CSS encapsulation)
  const shadow = host.attachShadow({ mode: "open" });

  // 3. Inject CSS
  const styleEl = document.createElement("style");
  let customCss = cssText;

  // Apply custom primary color if specified
  if (config.primaryColor) {
    const pc = config.primaryColor;
    const sc = config.secondaryColor || "#8b5cf6";
    customCss += `
      :host {
        --ai-primary: ${pc};
        --ai-primary-hover: ${pc};
        --ai-primary-gradient: linear-gradient(135deg, ${pc} 0%, ${sc} 100%);
        --ai-shadow-btn: 0 8px 20px -2px ${pc}70;
      }
    `;
  }
  if (config.headerColor) {
    customCss += `
      :host {
        --ai-bg-header: ${config.headerColor};
      }
    `;
  }

  styleEl.textContent = customCss;
  shadow.appendChild(styleEl);

  // 4. Create Mount Container inside Shadow DOM
  const mountPoint = document.createElement("div");
  mountPoint.id = "ai-chat-root";
  mountPoint.style.height = "100%";
  shadow.appendChild(mountPoint);

  // 5. Append Host to parent (body or inline container)
  parent.appendChild(host);

  // 6. Mount React App
  const root = createRoot(mountPoint);

  let widgetHandle: ChatWidgetHandle | null = null;
  let pendingLocked: boolean | undefined = config.locked;
  let chatOpen = false;
  let scrollLocked = false;
  let savedScrollY = 0;
  let prevHtmlOverflow = "";
  let prevHtmlOverscroll = "";
  let prevBody = {
    overflow: "",
    position: "",
    top: "",
    left: "",
    right: "",
    width: "",
  };

  const isMobile = () => window.matchMedia("(max-width: 480px)").matches;

  const setScrollLock = (lock: boolean) => {
    if (lock === scrollLocked) return;
    const html = document.documentElement;
    const body = document.body;
    if (lock) {
      savedScrollY = window.scrollY;
      prevHtmlOverflow = html.style.overflow;
      prevHtmlOverscroll = html.style.overscrollBehavior;
      prevBody = {
        overflow: body.style.overflow,
        position: body.style.position,
        top: body.style.top,
        left: body.style.left,
        right: body.style.right,
        width: body.style.width,
      };
      html.style.overflow = "hidden";
      html.style.overscrollBehavior = "none";
      body.style.overflow = "hidden";
      body.style.position = "fixed";
      body.style.top = `-${savedScrollY}px`;
      body.style.left = "0";
      body.style.right = "0";
      body.style.width = "100%";
    } else {
      html.style.overflow = prevHtmlOverflow;
      html.style.overscrollBehavior = prevHtmlOverscroll;
      body.style.overflow = prevBody.overflow;
      body.style.position = prevBody.position;
      body.style.top = prevBody.top;
      body.style.left = prevBody.left;
      body.style.right = prevBody.right;
      body.style.width = prevBody.width;
      window.scrollTo(0, savedScrollY);
    }
    scrollLocked = lock;
  };

  const restoreDockedHost = () => {
    host.style.top = "auto";
    host.style.width = "";
    host.style.height = "";
    host.style.overflow = "";
    host.style.background = "";
    host.style.pointerEvents = "none";
    host.style.bottom = dockedBottom;
    host.style.right = dockedRight;
    host.style.left = dockedLeft;
  };

  const applyMobileFullscreenHost = () => {
    const vv = window.visualViewport;
    const height = Math.round(vv?.height ?? window.innerHeight);
    const width = Math.round(vv?.width ?? window.innerWidth);
    const top = Math.round(vv?.offsetTop ?? 0);
    const left = Math.round(vv?.offsetLeft ?? 0);

    host.style.top = `${top}px`;
    host.style.left = `${left}px`;
    host.style.right = "auto";
    host.style.bottom = "auto";
    host.style.width = `${width}px`;
    host.style.height = `${height}px`;
    host.style.overflow = "hidden";
    host.style.background = "#ffffff";
    host.style.pointerEvents = "auto";
  };

  const updateHostLayout = (isOpen: boolean) => {
    if (isInline) return;
    chatOpen = isOpen;
    host.style.zIndex = isOpen ? "2147483647" : closedZIndex;

    const mobile = isMobile();
    setScrollLock(isOpen && mobile);

    if (isOpen && mobile) {
      applyMobileFullscreenHost();
    } else {
      restoreDockedHost();
    }
  };

  const onViewportChange = () => {
    if (isInline) return;
    const mobile = isMobile();
    if (chatOpen && mobile) {
      applyMobileFullscreenHost();
      setScrollLock(true);
      if (window.scrollY !== 0) {
        window.scrollTo(0, 0);
      }
    } else {
      if (chatOpen && !mobile) restoreDockedHost();
      if (!mobile) setScrollLock(false);
    }
  };

  window.visualViewport?.addEventListener("resize", onViewportChange);
  window.visualViewport?.addEventListener("scroll", onViewportChange);
  window.addEventListener("resize", onViewportChange);
  window.addEventListener("scroll", onViewportChange);

  root.render(
    <ChatWidget
      config={config}
      onOpenChange={updateHostLayout}
      onReady={(handle) => {
        widgetHandle = handle;
        if (pendingLocked !== undefined) {
          handle.setLocked?.(pendingLocked);
        }
      }}
    />,
  );

  // 7. Construct Instance API
  const instance: WidgetInstance = {
    open: () => widgetHandle?.open(),
    close: () => widgetHandle?.close(),
    toggle: () => widgetHandle?.toggle(),
    sendMessage: async (text: string, images?: string | string[]) => {
      await widgetHandle?.sendMessage(text, images);
    },
    clearHistory: () => widgetHandle?.clearHistory(),
    setChatId: (chatId, options) => {
      const parsedId =
        chatId !== undefined && chatId !== null && chatId !== ""
          ? Number(chatId)
          : undefined;
      instance.config = { ...instance.config, chatId: parsedId, ...options };
      widgetHandle?.setChatId(chatId, options);
    },
    setLocked: (locked?: boolean) => {
      pendingLocked = locked;
      instance.config = { ...instance.config, locked };
      widgetHandle?.setLocked?.(locked);
    },
    destroy: () => {
      window.visualViewport?.removeEventListener("resize", onViewportChange);
      window.visualViewport?.removeEventListener("scroll", onViewportChange);
      window.removeEventListener("resize", onViewportChange);
      window.removeEventListener("scroll", onViewportChange);
      setScrollLock(false);
      unregisterInstance(widgetId);
      root.unmount();
      host.remove();
    },
    config,
  };

  registerInstance(widgetId, instance);

  return instance;
}
