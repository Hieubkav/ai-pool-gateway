import React from "react";
import type { WidgetConfig, CustomerOptions } from "../types/widget.types";
import { useChat } from "../hooks/use-chat";
import { useMessageSearch } from "../hooks/use-message-search";
import { ChatLauncher } from "./ChatLauncher";
import { MessageList } from "./MessageList";
import { MessageSearch } from "./MessageSearch";
import { ChatInput } from "./ChatInput";
import { CtaSocial } from "./CtaSocial";

interface ChatWindowProps {
  config: WidgetConfig;
  isOpen: boolean;
  onClose: () => void;
  onClear: () => void;
  showSearch?: boolean;
  searchOpen?: boolean;
  onToggleSearch?: () => void;
  children?: React.ReactNode;
}

export const ChatWindow: React.FC<ChatWindowProps> = ({
  config,
  isOpen,
  onClose,
  // onClear,
  showSearch = false,
  searchOpen = false,
  onToggleSearch,
  children,
}) => {
  const {
    title = "Trợ lý AI",
    subtitle = "Sẵn sàng hỗ trợ bạn 24/7",
    botAvatar,
  } = config;

  return (
    <div
      className={`ai-window ${isOpen ? "visible" : ""}`}
      role="dialog"
      aria-modal="true"
      aria-label={title}
    >
      {/* Header */}
      <div className="ai-header">
        <div className="ai-header-info">
          <div
            className="ai-avatar"
            style={{
              background: config.primaryColor,
            }}
          >
            {botAvatar ? (
              <img src={botAvatar} alt={title} />
            ) : (
              <svg
                xmlns="http://www.w3.org/2000/svg"
                width="24"
                height="24"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                className="lucide lucide-bot preview-icon"
              >
                <path d="M12 8V4H8" />
                <rect width="16" height="12" x="4" y="8" rx="2" />
                <path d="M2 14h2" />
                <path d="M20 14h2" />
                <path d="M15 13v2" />
                <path d="M9 13v2" />
              </svg>
            )}
          </div>
          <div className="ai-header-text">
            <span className="ai-header-title">{title}</span>
            <span className="ai-header-status">
              <span className="ai-status-dot" />
              {subtitle}
            </span>
          </div>
        </div>

        <div className="ai-header-actions">
          {showSearch && (
            <button
              className={`ai-header-btn${searchOpen ? " active" : ""}`}
              onClick={onToggleSearch}
              title="Tìm tin nhắn"
              aria-label="Tìm tin nhắn"
              aria-pressed={searchOpen}
              type="button"
            >
              <svg
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.2"
                strokeLinecap="round"
                strokeLinejoin="round"
              >
                <circle cx="11" cy="11" r="8" />
                <line x1="21" y1="21" x2="16.65" y2="16.65" />
              </svg>
            </button>
          )}
          {/* Refresh / Clear Chat button */}
          {/* <button
            className="ai-header-btn"
            onClick={onClear}
            title="Làm mới cuộc trò chuyện"
            aria-label="Làm mới cuộc trò chuyện"
            type="button"
          >
            <svg
              width="16"
              height="16"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2"
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" />
              <path d="M21 3v5h-5" />
              <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" />
              <path d="M3 21v-5h5" />
            </svg>
          </button> */}

          {/* Close / Minimize button */}
          <button
            className="ai-header-btn"
            onClick={onClose}
            title="Đóng cửa sổ"
            aria-label="Đóng cửa sổ"
            type="button"
          >
            <svg
              width="18"
              height="18"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2.2"
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
          </button>
        </div>
      </div>

      {children}
    </div>
  );
};

export interface ChatWidgetHandle {
  open: () => void;
  close: () => void;
  toggle: () => void;
  sendMessage: (text: string, images?: string | string[]) => Promise<void>;
  clearHistory: () => void;
  setChatId: (
    chatId: number | string | undefined,
    options?: CustomerOptions,
  ) => void;
  setLocked?: (locked?: boolean) => void;
}

export interface ChatWidgetProps {
  config: WidgetConfig;
  onOpenChange?: (isOpen: boolean) => void;
  onReady?: (handle: ChatWidgetHandle) => void;
}

export const ChatWidget: React.FC<ChatWidgetProps> = ({
  config: baseConfig,
  onOpenChange,
  onReady,
}) => {
  // ChatId / Customer options đang được chọn — đổi lúc runtime qua instance.setChatId()
  const [chatOptions, setChatOptions] = React.useState<
    CustomerOptions & { chatId?: number; locked?: boolean }
  >({ chatId: baseConfig.chatId, locked: baseConfig.locked });

  const config = React.useMemo<WidgetConfig>(
    () => ({
      ...baseConfig,
      title: baseConfig.title,
      subtitle: baseConfig.subtitle,
      chatId: chatOptions.chatId ?? baseConfig.chatId,
      locked: "locked" in chatOptions ? chatOptions.locked : baseConfig.locked,
      realtimeNameSpace: baseConfig.realtimeNameSpace,
      realtimeToken: baseConfig.realtimeToken,
    }),
    [baseConfig, chatOptions],
  );

  const setChatId = React.useCallback(
    (chatId: number | string | undefined, options: CustomerOptions = {}) => {
      const parsedId =
        chatId !== undefined && chatId !== null && chatId !== ""
          ? Number(chatId)
          : undefined;
      setChatOptions({ chatId: parsedId, ...options });
    },
    [],
  );

  const setLocked = React.useCallback((locked?: boolean) => {
    setChatOptions((prev) => ({ ...prev, locked }));
  }, []);

  const {
    isOpen,
    unreadCount,
    isTyping,
    isBotActive,
    isLoadingHistory,
    customerName,
    assignedUser,
    staffTypingUser,
    usersById,
    notifyTyping,
    messages,
    suggestions,
    isLoadingMore,
    hasMore,
    loadMoreMessages,
    activeChatId,
    openChat,
    closeChat,
    toggleChat,
    clearChat,
    sendMessage,
    changeTypePhone,
    typeInput,
    showPhone,
  } = useChat(config);

  const searchEnabled = config.role === "system" || config.showSearch === true;
  const isCrmLocked =
    config.role === "system" &&
    (config.locked !== undefined
      ? config.locked || isLoadingHistory || !activeChatId
      : isBotActive || isLoadingHistory || !activeChatId);
  const crmLockMessage = isLoadingHistory ? (
    "Đang kiểm tra trạng thái..."
  ) : (
    <>
      AI đang bật · <strong>Tiếp quản</strong> để trả lời
    </>
  );
  const search = useMessageSearch(messages, activeChatId);
  const lockAutoScroll = Boolean(search.query.trim());
  const handleClose = React.useCallback(() => {
    search.close();
    closeChat();
  }, [closeChat, search.close]);
  const handleToggle = React.useCallback(() => {
    if (isOpen) search.close();
    toggleChat();
  }, [isOpen, search.close, toggleChat]);

  const positionClass =
    config.position === "bottom-left" ? "position-left" : "position-right";

  // Thông báo trạng thái đóng/mở ra ngoài để cập nhật z-index động cho host element
  React.useEffect(() => {
    onOpenChange?.(isOpen);
  }, [isOpen, onOpenChange]);

  // Expose API handles to caller
  React.useEffect(() => {
    onReady?.({
      open: openChat,
      close: handleClose,
      toggle: handleToggle,
      sendMessage,
      clearHistory: clearChat,
      setChatId,
      setLocked,
    });
  }, [
    openChat,
    handleClose,
    handleToggle,
    sendMessage,
    clearChat,
    setChatId,
    setLocked,
    onReady,
  ]);

  if (config.mode === "inline") {
    return (
      <div className="ai-inline">
        {searchEnabled && (
          <MessageSearch
            query={search.query}
            onQueryChange={search.setQuery}
            matchCount={search.matchCount}
            activeIndex={search.activeIndex}
            onPrev={() => search.go(-1)}
            onNext={() => search.go(1)}
          />
        )}
        <MessageList
          messages={messages}
          isTyping={isTyping}
          isBotActive={isBotActive}
          staffTypingUser={staffTypingUser}
          assignedUser={assignedUser}
          usersById={usersById}
          suggestions={suggestions}
          onSelectSuggestion={sendMessage}
          botAvatar={config.botAvatar}
          hasMore={hasMore}
          isLoadingMore={isLoadingMore}
          onLoadMore={loadMoreMessages}
          isOpen={true}
          chatId={activeChatId}
          role={config.role}
          primaryColor={config.primaryColor}
          hitKeys={search.hitKeys}
          activeHitKey={search.activeKey}
          lockAutoScroll={lockAutoScroll}
          showSenderLabels={config.showSenderLabels}
          botName={config.title}
          staffLabel={config.staffLabel}
          customerName={customerName || config.customerName}
        />
        {!isCrmLocked &&
          ((suggestions && suggestions.length > 0 && !isTyping) ||
            (showPhone && config.role === "user")) && (
            <div
              className="ai-suggestions-container"
              style={{
                marginBottom: "8px",
                padding: "0 8px",
              }}
            >
              {!!(showPhone && config.role === "user") && (
                <button
                  className="ai-suggestion-chip"
                  onClick={changeTypePhone}
                  type="button"
                >
                  <span>Gửi số điện thoại để được gọi lại </span>
                </button>
              )}
              {suggestions &&
                suggestions.length > 0 &&
                !isTyping &&
                suggestions.map((item, idx) => (
                  <button
                    key={idx}
                    className="ai-suggestion-chip"
                    onClick={() => sendMessage?.(item)}
                    type="button"
                  >
                    {item}
                  </button>
                ))}
            </div>
          )}
        <ChatInput
          disabled={isTyping}
          locked={isCrmLocked}
          lockedMessage={crmLockMessage}
          onSend={sendMessage}
          onTypingChange={notifyTyping}
          placeholder={config.placeholder}
          apiUrl={config.apiUrl}
          widgetId={config.widgetId}
          typeInput={typeInput}
        />
      </div>
    );
  }

  return (
    <div
      className={`ai-widget-container ${positionClass} ${isOpen ? "open" : "closed"}`}
    >
      <ChatWindow
        config={config}
        isOpen={isOpen}
        onClose={handleClose}
        onClear={clearChat}
        showSearch={searchEnabled}
        searchOpen={search.open}
        onToggleSearch={search.toggle}
      >
        {searchEnabled && search.open && (
          <MessageSearch
            query={search.query}
            onQueryChange={search.setQuery}
            matchCount={search.matchCount}
            activeIndex={search.activeIndex}
            onPrev={() => search.go(-1)}
            onNext={() => search.go(1)}
            onClose={search.close}
            autoFocus
          />
        )}
        <MessageList
          messages={messages}
          isTyping={isTyping}
          isBotActive={isBotActive}
          staffTypingUser={staffTypingUser}
          assignedUser={assignedUser}
          usersById={usersById}
          suggestions={suggestions}
          onSelectSuggestion={sendMessage}
          botAvatar={config.botAvatar}
          hasMore={hasMore}
          isLoadingMore={isLoadingMore}
          onLoadMore={loadMoreMessages}
          isOpen={isOpen}
          chatId={activeChatId}
          role={config.role}
          primaryColor={config.primaryColor}
          hitKeys={search.hitKeys}
          activeHitKey={search.activeKey}
          lockAutoScroll={lockAutoScroll}
          showSenderLabels={config.showSenderLabels}
          botName={config.title}
          staffLabel={config.staffLabel}
          customerName={customerName || config.customerName}
        />
        {!isCrmLocked &&
          ((suggestions && suggestions.length > 0 && !isTyping) ||
            (showPhone && config.role === "user")) && (
            <div
              className="ai-suggestions-container"
              style={{
                marginBottom: "8px",
                padding: "0 8px",
              }}
            >
              {!!(showPhone && config.role === "user") && (
                <button
                  className="ai-suggestion-chip"
                  onClick={changeTypePhone}
                  type="button"
                >
                  <span>Gửi số điện thoại để được gọi lại </span>
                </button>
              )}
              {suggestions &&
                suggestions.length > 0 &&
                !isTyping &&
                suggestions.map((item, idx) => (
                  <button
                    key={idx}
                    className="ai-suggestion-chip"
                    onClick={() => sendMessage?.(item)}
                    type="button"
                  >
                    {item}
                  </button>
                ))}
            </div>
          )}
        {(config.zalo || config.messenger) && !suggestions.length && (
          <CtaSocial config={config} />
        )}
        <ChatInput
          disabled={isTyping}
          locked={isCrmLocked}
          lockedMessage={crmLockMessage}
          onSend={sendMessage}
          onTypingChange={notifyTyping}
          placeholder={config.placeholder}
          apiUrl={config.apiUrl}
          widgetId={config.widgetId}
          typeInput={typeInput}
        />
      </ChatWindow>

      <ChatLauncher
        isOpen={isOpen}
        unreadCount={unreadCount}
        onClick={handleToggle}
        title={config.title}
        color={config.primaryColor}
        tooltipText={config.tooltipText}
        tooltipDelay={config.tooltipDelay}
        position={config.position}
      />
    </div>
  );
};
