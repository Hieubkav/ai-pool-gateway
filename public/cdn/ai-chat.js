(function () {
  if (window.__aiChatWidgetMounted) return;

  var currentScript = document.currentScript;

  function detectBaseUrl(scriptEl) {
    if (scriptEl && scriptEl.src) {
      try {
        return new URL(scriptEl.src).origin;
      } catch (e) {}
    }
    return window.location.origin;
  }

  var state = {
    code: currentScript ? (currentScript.getAttribute("data-code") || "") : "",
    apiBase: currentScript ? (currentScript.getAttribute("data-api-url") || detectBaseUrl(currentScript)) : window.location.origin,
    botName: (currentScript && currentScript.getAttribute("data-bot-name")) || "Trợ lý AI",
    welcomeMessage: (currentScript && currentScript.getAttribute("data-welcome")) || "Xin chào! Tôi có thể giúp gì cho bạn hôm nay?",
    placeholder: (currentScript && currentScript.getAttribute("data-placeholder")) || "Nhập câu hỏi của bạn...",
    primaryColor: (currentScript && currentScript.getAttribute("data-color")) || "#2563eb",
    position: (currentScript && currentScript.getAttribute("data-position")) || "bottom-right",
    isOpen: false,
    isSending: false,
    messages: [],
    shadow: null,
    host: null,
  };

  function cleanApiBase(url) {
    return String(url || "").replace(/\/+$/, "");
  }

  function storageKey() {
    return "ai_chat_history_" + (state.code || "default");
  }

  function loadHistory() {
    try {
      var raw = sessionStorage.getItem(storageKey());
      if (raw) {
        var parsed = JSON.parse(raw);
        if (Array.isArray(parsed)) {
          state.messages = parsed.slice(-20);
        }
      }
    } catch (e) {}
  }

  function saveHistory() {
    try {
      sessionStorage.setItem(storageKey(), JSON.stringify(state.messages.slice(-20)));
    } catch (e) {}
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function formatText(text) {
    var html = escapeHtml(text);
    html = html.replace(/```([\s\S]*?)```/g, function (_, code) {
      return "<pre><code>" + code.replace(/^\n+|\n+$/g, "") + "</code></pre>";
    });
    html = html.replace(/`([^`\n]+)`/g, "<code>$1</code>");
    html = html.replace(/\*\*([^*\n]+)\*\*/g, "<strong>$1</strong>");
    html = html.replace(/\n/g, "<br>");
    return html;
  }

  function buildStyles() {
    var isLeft = state.position === "bottom-left";
    var side = isLeft ? "left: 20px;" : "right: 20px;";
    return [
      ":host { all: initial; font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }",
      "* { box-sizing: border-box; }",
      ".wrap { position: fixed; bottom: 20px; " + side + " z-index: 2147483000; }",
      ".fab { width: 56px; height: 56px; border-radius: 50%; border: 0; background: " + state.primaryColor + "; color: #fff; cursor: pointer; box-shadow: 0 10px 25px rgba(15,23,42,0.28); display: flex; align-items: center; justify-content: center; transition: transform .18s ease; }",
      ".fab:hover { transform: scale(1.06); }",
      ".panel { position: fixed; bottom: 88px; " + side + " width: 370px; max-width: calc(100vw - 24px); height: 520px; max-height: calc(100vh - 110px); background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 20px 50px rgba(15,23,42,0.24); display: none; flex-direction: column; overflow: hidden; z-index: 2147483000; }",
      ".panel.open { display: flex; }",
      ".hdr { background: " + state.primaryColor + "; color: #fff; padding: 14px 16px; display: flex; align-items: center; justify-content: space-between; gap: 8px; }",
      ".hdr-title { font-size: 15px; font-weight: 700; margin: 0; }",
      ".hdr-sub { font-size: 11px; opacity: .88; }",
      ".hdr-btns { display: flex; gap: 6px; }",
      ".icon-btn { background: rgba(255,255,255,0.18); border: 0; color: #fff; width: 28px; height: 28px; border-radius: 7px; cursor: pointer; font-size: 13px; display: flex; align-items: center; justify-content: center; }",
      ".icon-btn:hover { background: rgba(255,255,255,0.28); }",
      ".msgs { flex: 1; padding: 14px; overflow-y: auto; background: #f8fafc; display: flex; flex-direction: column; gap: 10px; }",
      ".msg { max-width: 85%; padding: 10px 13px; border-radius: 12px; font-size: 13.5px; line-height: 1.5; word-break: break-word; }",
      ".msg.bot { align-self: flex-start; background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-bottom-left-radius: 4px; }",
      ".msg.user { align-self: flex-end; background: " + state.primaryColor + "; color: #fff; border-bottom-right-radius: 4px; }",
      ".msg.err { align-self: flex-start; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }",
      ".msg pre { background: #0f172a; color: #e2e8f0; padding: 8px 10px; border-radius: 8px; overflow-x: auto; font-size: 12px; margin: 6px 0; }",
      ".msg code { background: rgba(15,23,42,0.08); padding: 1px 4px; border-radius: 4px; font-size: 12px; }",
      ".msg pre code { background: transparent; padding: 0; }",
      ".ftr { padding: 10px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; gap: 8px; align-items: flex-end; }",
      ".input { flex: 1; border: 1px solid #cbd5e1; border-radius: 10px; padding: 9px 11px; font-size: 13.5px; font-family: inherit; resize: none; max-height: 96px; min-height: 38px; outline: none; color: #0f172a; background: #fff; }",
      ".input:focus { border-color: " + state.primaryColor + "; }",
      ".send { border: 0; background: " + state.primaryColor + "; color: #fff; border-radius: 10px; padding: 9px 14px; font-size: 13px; font-weight: 600; cursor: pointer; height: 38px; }",
      ".send:disabled { opacity: .55; cursor: not-allowed; }",
    ].join("\n");
  }

  function renderMessages() {
    if (!state.shadow) return;
    var container = state.shadow.getElementById("ai-msgs");
    if (!container) return;

    var html = '<div class="msg bot">' + formatText(state.welcomeMessage) + "</div>";
    for (var i = 0; i < state.messages.length; i++) {
      var m = state.messages[i];
      var cls = m.role === "user" ? "user" : (m.error ? "err" : "bot");
      html += '<div class="msg ' + cls + '">' + formatText(m.content) + "</div>";
    }
    if (state.isSending) {
      html += '<div class="msg bot">Đang suy nghĩ...</div>';
    }
    container.innerHTML = html;
    container.scrollTop = container.scrollHeight;
  }

  function mountDom() {
    if (!state.host) {
      state.host = document.createElement("div");
      state.host.id = "cf-ai-chat-widget";
      document.body.appendChild(state.host);
      state.shadow = state.host.attachShadow({ mode: "open" });
    }

    state.shadow.innerHTML = [
      "<style>" + buildStyles() + "</style>",
      '<div class="wrap">',
      '  <div class="panel' + (state.isOpen ? " open" : "") + '" id="ai-panel">',
      '    <div class="hdr">',
      '      <div><div class="hdr-title">' + escapeHtml(state.botName) + '</div><div class="hdr-sub">Powered by Workers AI</div></div>',
      '      <div class="hdr-btns">',
      '        <button type="button" class="icon-btn" id="ai-reset" title="Làm mới hội thoại">&#8635;</button>',
      '        <button type="button" class="icon-btn" id="ai-close" title="Đóng">&times;</button>',
      "      </div>",
      "    </div>",
      '    <div class="msgs" id="ai-msgs"></div>',
      '    <form class="ftr" id="ai-form">',
      '      <textarea class="input" id="ai-input" rows="1" placeholder="' + escapeHtml(state.placeholder) + '"></textarea>',
      '      <button type="submit" class="send" id="ai-send">Gửi</button>',
      "    </form>",
      "  </div>",
      '  <button type="button" class="fab" id="ai-fab" aria-label="Mở chat AI">',
      '    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
      "  </button>",
      "</div>",
    ].join("\n");

    state.shadow.getElementById("ai-fab").addEventListener("click", toggle);
    state.shadow.getElementById("ai-close").addEventListener("click", close);
    state.shadow.getElementById("ai-reset").addEventListener("click", reset);
    state.shadow.getElementById("ai-form").addEventListener("submit", handleSubmit);

    var input = state.shadow.getElementById("ai-input");
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter" && !e.shiftKey) {
        e.preventDefault();
        handleSubmit(e);
      }
    });

    renderMessages();
  }

  function handleSubmit(e) {
    if (e) e.preventDefault();
    if (state.isSending || !state.shadow) return;

    var input = state.shadow.getElementById("ai-input");
    var sendBtn = state.shadow.getElementById("ai-send");
    var text = (input.value || "").trim();
    if (!text) return;

    if (!state.code) {
      state.messages.push({ role: "assistant", content: "Chưa cấu hình data-code cho widget.", error: true });
      renderMessages();
      return;
    }

    input.value = "";
    state.messages.push({ role: "user", content: text });
    state.isSending = true;
    sendBtn.disabled = true;
    saveHistory();
    renderMessages();

    var apiPayloadMessages = state.messages
      .filter(function (m) { return !m.error && (m.role === "user" || m.role === "assistant"); })
      .slice(-16)
      .map(function (m) { return { role: m.role, content: m.content }; });

    fetch(cleanApiBase(state.apiBase) + "/api/widget/chat", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "X-Widget-Code": state.code,
      },
      body: JSON.stringify({ messages: apiPayloadMessages }),
    })
      .then(function (res) {
        return res.json().then(function (data) {
          return { ok: res.ok, data: data };
        });
      })
      .then(function (result) {
        if (!result.ok) {
          state.messages.push({
            role: "assistant",
            content: (result.data && result.data.error) || "Không thể nhận phản hồi từ AI.",
            error: true,
          });
        } else {
          state.messages.push({
            role: "assistant",
            content: result.data.reply || "(Trống)",
          });
        }
      })
      .catch(function () {
        state.messages.push({
          role: "assistant",
          content: "Lỗi kết nối tới server API.",
          error: true,
        });
      })
      .finally(function () {
        state.isSending = false;
        sendBtn.disabled = false;
        saveHistory();
        renderMessages();
      });
  }

  function fetchConfig() {
    if (!state.code) return;

    fetch(cleanApiBase(state.apiBase) + "/api/widget/config?code=" + encodeURIComponent(state.code), {
      method: "GET",
      headers: {
        "Accept": "application/json",
        "X-Widget-Code": state.code,
      },
    })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (cfg) {
        if (!cfg) return;
        if (cfg.bot_name) state.botName = cfg.bot_name;
        if (cfg.welcome_message) state.welcomeMessage = cfg.welcome_message;
        if (cfg.placeholder_text) state.placeholder = cfg.placeholder_text;
        if (cfg.primary_color) state.primaryColor = cfg.primary_color;
        if (cfg.position) state.position = cfg.position;
        mountDom();
      })
      .catch(function () {});
  }

  function open() {
    state.isOpen = true;
    if (state.shadow) {
      var panel = state.shadow.getElementById("ai-panel");
      if (panel) panel.classList.add("open");
    }
  }

  function close() {
    state.isOpen = false;
    if (state.shadow) {
      var panel = state.shadow.getElementById("ai-panel");
      if (panel) panel.classList.remove("open");
    }
  }

  function toggle() {
    state.isOpen ? close() : open();
  }

  function reset() {
    state.messages = [];
    saveHistory();
    renderMessages();
  }

  function init(opts) {
    if (opts && typeof opts === "object") {
      if (opts.code) state.code = opts.code;
      if (opts.apiUrl) state.apiBase = opts.apiUrl;
      if (opts.botName) state.botName = opts.botName;
      if (opts.welcomeMessage) state.welcomeMessage = opts.welcomeMessage;
      if (opts.primaryColor) state.primaryColor = opts.primaryColor;
      if (opts.position) state.position = opts.position;
    }
    loadHistory();
    mountDom();
    fetchConfig();
  }

  window.AIChatWidget = {
    init: init,
    open: open,
    close: close,
    toggle: toggle,
    reset: reset,
  };

  function autoBoot() {
    window.__aiChatWidgetMounted = true;
    if (state.code) {
      loadHistory();
      mountDom();
      fetchConfig();
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", autoBoot);
  } else {
    autoBoot();
  }
})();
