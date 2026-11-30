import React, { useEffect, useRef, useLayoutEffect, useMemo } from "react";
import type { ChatMessage, ChatUser } from "../types/widget.types";
import { messageKey } from "../hooks/use-message-search";
import { resolveMessageStaff } from "../utils/chat-user";
import Markdown from "react-markdown";
import remarkGfm from "remark-gfm";
interface MessageListProps {
  messages: ChatMessage[];
  isTyping: boolean;
  isBotActive?: boolean;
  staffTypingUser?: ChatUser | null;
  assignedUser?: ChatUser | null;
  usersById?: Record<string, ChatUser>;
  suggestions?: string[];
  onSelectSuggestion?: (suggestion: string) => void;
  botAvatar?: string;
  hasMore?: boolean;
  isLoadingMore?: boolean;
  onLoadMore?: () => void;
  isOpen?: boolean;
  chatId?: number;
  role?: string;
  primaryColor?: string;
  hitKeys?: string[];
  activeHitKey?: string | null;
  lockAutoScroll?: boolean;
  showSenderLabels?: boolean;
  botName?: string;
  staffLabel?: string;
  customerName?: string;
}

const DEFAULT_BOT_NAME = "Trợ lý AI";
const DEFAULT_STAFF_LABEL = "Nhân viên tư vấn";
const DEFAULT_CUSTOMER_LABEL = "Khách hàng";
const DEFAULT_CRM_SYSTEM_LABEL = "Hệ thống";

/**
 * Xác định các vị trí chuyển từ bot sang nhân viên (chỉ bot -> người, bỏ qua người -> bot).
 */
function computeTakeoverTimeline(
  messages: ChatMessage[],
  usersById: Record<string, ChatUser> | undefined,
  assignedUser: ChatUser | null,
  staffName: string,
  isBotActive: boolean,
): {
  dividerBeforeIdx: Map<number, string>;
  trailingTakeoverLabel: string | null;
} {
  const dividerBeforeIdx = new Map<number, string>();
  let mode: "bot" | "human" = "bot";

  for (let i = 0; i < messages.length; i += 1) {
    const msg = messages[i];
    if (msg.id === 0 || msg.role !== "system") continue;

    if (msg.user_id != null) {
      if (mode === "bot") {
        const actor = resolveMessageStaff(msg, usersById, assignedUser);
        const actorName = actor?.name?.trim() || staffName;
        dividerBeforeIdx.set(i, `${actorName} sẽ tiếp quản cuộc hội thoại này`);
        mode = "human";
      }
    } else if (mode === "human") {
      mode = "bot";
    }
  }

  const trailingTakeoverLabel =
    mode === "bot" && !isBotActive
      ? `${assignedUser?.name?.trim() || staffName} sẽ tiếp quản cuộc hội thoại này`
      : null;

  return { dividerBeforeIdx, trailingTakeoverLabel };
}

function otherPartyLabel(
  msg: ChatMessage,
  viewerRole: string | undefined,
  showSenderLabels: boolean | undefined,
  botName: string,
  staffLabel: string,
  staffUser: ChatUser | null,
): string | null {
  if (showSenderLabels === false) return null;
  if (msg.role === (viewerRole ?? "user")) return null;
  if (msg.role !== "system") return null;
  if (msg.user_id != null) {
    return staffUser?.name?.trim() || staffLabel;
  }
  return botName;
}

function formatMessageTimestamp(msg: ChatMessage, use24Hour: boolean): string {
  if (msg.status === "sending") return "Đang gửi…";
  if (msg.status === "error") return "⚠ Gửi thất bại";
  const timestamp = msg.created_at ? new Date(msg.created_at).getTime() : 0;
  if (!timestamp || Number.isNaN(timestamp)) return "";
  const date = new Date(timestamp);
  return use24Hour
    ? date.toLocaleTimeString("vi-VN", {
        hour: "2-digit",
        minute: "2-digit",
        hourCycle: "h23",
      })
    : date.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
}

function getCrmSenderLabel(
  msg: ChatMessage,
  customerDisplayName: string,
  staffName: string,
  staffUser: ChatUser | null,
): string {
  if (msg.role === "user") {
    return msg.chat?.data?.name?.trim() || customerDisplayName;
  }
  if (msg.user_id != null) {
    return staffUser?.name?.trim() || staffName;
  }
  return DEFAULT_CRM_SYSTEM_LABEL;
}

/**
 * Format markdown-like bold (**text**) and line breaks cleanly without heavy external libraries
 */
function renderFormattedContent(content: string) {
  return (
    <div
      className="ai-markdown"
      style={{
        maxWidth: "100%",
        minWidth: 0,
        overflowWrap: "anywhere",
        wordBreak: "break-word",
      }}
    >
      <Markdown
        remarkPlugins={[remarkGfm]}
        components={{
          a: ({ href, children, title }) => (
            <a
              href={href}
              title={title}
              target="_blank"
              rel="noopener noreferrer"
            >
              {children}
            </a>
          ),
        }}
      >
        {content}
      </Markdown>
    </div>
  );
}

function isImageUrl(url: string): boolean {
  if (!url) return false;
  if (url.startsWith("data:image/") || url.startsWith("blob:")) return true;
  try {
    const pathname = new URL(url, "https://dummy.local").pathname.toLowerCase();
    return /\.(jpg|jpeg|png|gif|webp|svg|bmp|ico|avif)$/i.test(pathname);
  } catch {
    return /\.(jpg|jpeg|png|gif|webp|svg|bmp|ico|avif)(\?.*)?$/i.test(url);
  }
}

function getFileNameFromUrl(url: string): string {
  try {
    const pathname = new URL(url, "https://dummy.local").pathname;
    const segments = pathname.split("/").filter(Boolean);
    const last = segments[segments.length - 1];
    return decodeURIComponent(last || "Tệp đính kèm");
  } catch {
    return "Tệp đính kèm";
  }
}

function getFileExtension(filename: string): string {
  const parts = filename.split(".");
  if (parts.length > 1) {
    return parts.pop()!.toUpperCase().slice(0, 5);
  }
  return "FILE";
}

export const MessageList: React.FC<MessageListProps> = ({
  messages,
  isTyping,
  isBotActive = true,
  staffTypingUser = null,
  assignedUser = null,
  usersById,
  suggestions = [],
  // onSelectSuggestion,
  // botAvatar,
  hasMore = false,
  isLoadingMore = false,
  onLoadMore,
  isOpen = true,
  chatId,
  role,
  primaryColor,
  hitKeys,
  activeHitKey = null,
  lockAutoScroll = false,
  showSenderLabels = true,
  botName = DEFAULT_BOT_NAME,
  staffLabel = DEFAULT_STAFF_LABEL,
  customerName = "",
}) => {
  const isCrmView = role === "system";
  const assistantName = botName.trim() || DEFAULT_BOT_NAME;
  const staffName = staffLabel.trim() || DEFAULT_STAFF_LABEL;
  const customerDisplayName = customerName.trim() || DEFAULT_CUSTOMER_LABEL;
  const { dividerBeforeIdx, trailingTakeoverLabel } = useMemo(
    () =>
      computeTakeoverTimeline(
        messages,
        usersById,
        assignedUser,
        staffName,
        isBotActive,
      ),
    [messages, usersById, assignedUser, staffName, isBotActive],
  );
  const containerRef = useRef<HTMLDivElement>(null);
  const bottomRef = useRef<HTMLDivElement>(null);
  const rowRefs = useRef<Map<string, HTMLDivElement>>(new Map());
  const prevScrollHeightRef = useRef<number>(0);
  const prevScrollTopRef = useRef<number>(0);
  const lastScrollTopRef = useRef<number>(0);
  const isPrependingRef = useRef<boolean>(false);
  const isInitialScrollDoneRef = useRef<boolean>(false);
  const hitSet = useMemo(() => new Set(hitKeys), [hitKeys]);

  // Reset scroll status when changing chat
  useEffect(() => {
    isInitialScrollDoneRef.current = false;
  }, [chatId]);

  // When chat window becomes visible, scroll to bottom
  useEffect(() => {
    if (isOpen) {
      requestAnimationFrame(() => {
        const container = containerRef.current;
        if (container) {
          container.scrollTop = container.scrollHeight;
          lastScrollTopRef.current = container.scrollTop;
          isInitialScrollDoneRef.current = true;
        }
      });
    }
  }, [isOpen]);

  // Handle scroll-to-top detection
  const handleScroll = () => {
    const container = containerRef.current;
    if (!container) return;

    const currentScrollTop = container.scrollTop;
    // Only detect scroll when scrolling UP
    const isScrollingUp = currentScrollTop < lastScrollTopRef.current;
    lastScrollTopRef.current = currentScrollTop;

    // 1. Initial scroll to bottom must be completed first
    if (!isInitialScrollDoneRef.current) {
      if (currentScrollTop > 50) {
        isInitialScrollDoneRef.current = true;
      }
      return;
    }

    // 2. Container must have enough content to actually scroll
    if (container.scrollHeight <= container.clientHeight + 10) {
      return;
    }

    // 3. User is actively scrolling up near top (<= 30px)
    if (
      isScrollingUp &&
      currentScrollTop <= 30 &&
      hasMore &&
      !isLoadingMore &&
      !isPrependingRef.current
    ) {
      prevScrollHeightRef.current = container.scrollHeight;
      prevScrollTopRef.current = currentScrollTop;
      isPrependingRef.current = true;
      onLoadMore?.();
    }
  };

  // Adjust scroll position after messages change
  useLayoutEffect(() => {
    const container = containerRef.current;
    if (!container) return;

    if (isPrependingRef.current) {
      const heightDiff = container.scrollHeight - prevScrollHeightRef.current;
      if (heightDiff > 0) {
        container.scrollTop = prevScrollTopRef.current + heightDiff;
        lastScrollTopRef.current = container.scrollTop;
      }
      isPrependingRef.current = false;
    } else {
      if (!isInitialScrollDoneRef.current) {
        // Initial load of history: jump to bottom instantly
        container.scrollTop = container.scrollHeight;
        lastScrollTopRef.current = container.scrollTop;
        requestAnimationFrame(() => {
          if (container) {
            container.scrollTop = container.scrollHeight;
            lastScrollTopRef.current = container.scrollTop;
            isInitialScrollDoneRef.current = true;
          }
        });
      } else if (!lockAutoScroll) {
        // Subsequent new message (user sent or bot replied): scroll smoothly to bottom
        container.scrollTo({ top: container.scrollHeight, behavior: "smooth" });
        lastScrollTopRef.current = container.scrollTop;
      }
    }
  }, [messages, lockAutoScroll]);

  // Auto-scroll on bot typing, staff typing, takeover divider, or suggestions change
  useEffect(() => {
    if (
      !lockAutoScroll &&
      !isPrependingRef.current &&
      isInitialScrollDoneRef.current
    ) {
      containerRef.current?.scrollTo({
        top: containerRef.current.scrollHeight,
        behavior: "smooth",
      });
    }
  }, [
    isTyping,
    staffTypingUser,
    isBotActive,
    assignedUser,
    suggestions,
    lockAutoScroll,
  ]);

  useEffect(() => {
    if (!activeHitKey) return;
    rowRefs.current.get(activeHitKey)?.scrollIntoView({
      block: "center",
      behavior: "smooth",
    });
  }, [activeHitKey]);

  // Safety cleanup: if loading finished without messages changing (e.g. error or empty)
  useEffect(() => {
    if (!isLoadingMore && isPrependingRef.current) {
      isPrependingRef.current = false;
    }
  }, [isLoadingMore]);

  return (
    <div
      className={`ai-messages${isCrmView ? " ai-messages-crm" : ""}`}
      ref={containerRef}
      onScroll={handleScroll}
    >
      {isLoadingMore && (
        <div className="ai-loading-more">
          <div className="ai-loading-more-spinner" />
          <span>Đang tải tin nhắn cũ...</span>
        </div>
      )}
      {messages.map((msg, idx) => {
        const isUser = msg.role === "user";
        const key = messageKey(msg, idx);
        const isHit = hitSet.has(key);
        const isActiveHit = activeHitKey === key;
        const isStaffMsg = msg.role === "system" && msg.user_id != null;
        const staffUser = isStaffMsg
          ? resolveMessageStaff(msg, usersById, assignedUser)
          : null;
        const sender = otherPartyLabel(
          msg,
          role,
          showSenderLabels,
          assistantName,
          staffName,
          staffUser,
        );
        const crmSender = isCrmView
          ? getCrmSenderLabel(msg, customerDisplayName, staffName, staffUser)
          : null;
        const timeText = formatMessageTimestamp(msg, isCrmView);
        const takeoverDividerLabel = dividerBeforeIdx.get(idx);

        const attachmentsNode = (() => {
          const allUrls = msg.files && msg.files.length > 0 ? msg.files : [];
          if (allUrls.length === 0) return null;

          const images = allUrls.filter(isImageUrl);
          const files = allUrls.filter((url) => !isImageUrl(url));

          return (
            <>
              {images.length > 0 && (
                <div
                  className={`ai-msg-images-grid grid-${Math.min(images.length, 4)}`}
                >
                  {images.map((imgUrl, imgIdx) => (
                    <div key={imgIdx} className="ai-msg-image-wrap">
                      <img
                        src={imgUrl}
                        alt={`Hình ảnh đính kèm ${imgIdx + 1}`}
                        className="ai-msg-image"
                        onClick={() => {
                          if (typeof window !== "undefined") {
                            const win = window.open();
                            win?.document.write(
                              `<body style="margin:0;background:#0f172a;display:flex;align-items:center;justify-content:center;height:100vh;"><img src="${imgUrl}" style="max-width:95%;max-height:95vh;border-radius:8px;box-shadow:0 8px 30px rgba(0,0,0,0.5);" /></body>`,
                            );
                          }
                        }}
                      />
                    </div>
                  ))}
                </div>
              )}

              {files.length > 0 && (
                <div className="ai-msg-files-list">
                  {files.map((fileUrl, fIdx) => {
                    const fileName = getFileNameFromUrl(fileUrl);
                    const ext = getFileExtension(fileName);
                    return (
                      <a
                        key={fIdx}
                        href={fileUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        download={fileName}
                        className="ai-msg-file-card"
                        title={`Tải xuống hoặc mở ${fileName}`}
                      >
                        <div className="ai-msg-file-badge">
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
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                            <polyline points="14 2 14 8 20 8" />
                            <line x1="16" y1="13" x2="8" y2="13" />
                            <line x1="16" y1="17" x2="8" y2="17" />
                          </svg>
                          <span className="ai-msg-file-ext">{ext}</span>
                        </div>
                        <div className="ai-msg-file-info">
                          <span className="ai-msg-file-name" title={fileName}>
                            {fileName}
                          </span>
                          <span className="ai-msg-file-sub">
                            Tệp đính kèm • Nhấn để tải
                          </span>
                        </div>
                        <div className="ai-msg-file-action-icon">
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
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                            <polyline points="7 10 12 15 17 10" />
                            <line x1="12" y1="15" x2="12" y2="3" />
                          </svg>
                        </div>
                      </a>
                    );
                  })}
                </div>
              )}
            </>
          );
        })();

        return (
          <React.Fragment key={msg.id || `msg-${idx}`}>
            {takeoverDividerLabel && (
              <div className="ai-takeover-divider" role="status">
                <span className="ai-takeover-text">{takeoverDividerLabel}</span>
              </div>
            )}
            <div
              ref={(el) => {
                if (el) rowRefs.current.set(key, el);
                else rowRefs.current.delete(key);
              }}
              className={`ai-message-row ${isUser ? "user" : "system"}${isHit ? " ai-search-hit" : ""}${isActiveHit ? " ai-search-hit-active" : ""}`}
              style={{
                alignSelf: msg.role === role ? "flex-end" : "flex-start",
              }}
            >
              <div className="ai-msg-content">
                {isCrmView ? (
                  <div
                    className={`ai-bubble ai-crm-card ${isUser ? "ai-crm-card-customer" : "ai-crm-card-system"}`}
                    style={{
                      maxWidth: "100%",
                      minWidth: 0,
                      overflowWrap: "anywhere",
                      wordBreak: "break-word",
                    }}
                  >
                    <div className="ai-crm-card-header">
                      <span className="ai-crm-card-sender">{crmSender}</span>
                      {timeText && (
                        <span className="ai-crm-card-meta">• {timeText}</span>
                      )}
                    </div>
                    {attachmentsNode}
                    {msg.content && renderFormattedContent(msg.content)}
                  </div>
                ) : (
                  <>
                    {sender ? (
                      <span className="ai-msg-sender">{sender}</span>
                    ) : null}
                    {attachmentsNode}
                    {msg.content && (
                      <div
                        className="ai-bubble"
                        style={{
                          borderBottomRightRadius:
                            msg.role === role ? "4px" : "16px",
                          borderBottomLeftRadius:
                            msg.role === role ? "16px" : "4px",
                          color: msg.role === role ? "#ffffff" : "#1e293b",
                          background:
                            msg.role !== role ? "#f1f5f9" : primaryColor,
                          border: msg.role !== role ? "1px solid #e2e8f0" : "",
                          borderColor: msg.role !== role ? "#e2e8f0" : "",
                          boxShadow: msg.role !== role ? "none" : "",
                          maxWidth: "100%",
                          minWidth: 0,
                          overflowWrap: "anywhere",
                          wordBreak: "break-word",
                        }}
                      >
                        {renderFormattedContent(msg.content)}
                      </div>
                    )}
                    <span
                      className="ai-msg-time"
                      style={{
                        alignSelf:
                          msg.role === role ? "flex-end" : "flex-start",
                      }}
                    >
                      {timeText}
                    </span>
                  </>
                )}
              </div>
            </div>
          </React.Fragment>
        );
      })}

      {trailingTakeoverLabel && (
        <div className="ai-takeover-divider" role="status">
          <span className="ai-takeover-text">{trailingTakeoverLabel}</span>
        </div>
      )}

      {(() => {
        let typingLabel: string | null = null;

        if (staffTypingUser) {
          if (isCrmView) {
            typingLabel = `${customerDisplayName} đang soạn tin nhắn...`;
          } else {
            const typingActor =
              staffTypingUser.name || staffTypingUser.avatar
                ? staffTypingUser
                : (assignedUser ?? staffTypingUser);
            const typingName = typingActor?.name?.trim() || staffName;
            typingLabel = `${typingName} đang trả lời...`;
          }
        } else if (isTyping) {
          typingLabel = `${isCrmView ? DEFAULT_CRM_SYSTEM_LABEL : assistantName} đang soạn câu trả lời...`;
        }

        if (!typingLabel) {
          return null;
        }

        return (
          <div className="ai-message-row system ai-typing-row">
            <div className="ai-typing-indicator" aria-label={typingLabel}>
              <div className="ai-typing-dots" aria-hidden="true">
                <div className="ai-typing-dot" />
                <div className="ai-typing-dot" />
                <div className="ai-typing-dot" />
              </div>
              {staffTypingUser || showSenderLabels !== false ? (
                <span className="ai-typing-text">{typingLabel}</span>
              ) : null}
            </div>
          </div>
        );
      })()}

      {/* {suggestions && suggestions.length > 0 && !isTyping && (
        <div className="ai-suggestions-container">
          {suggestions.map((item, idx) => (
            <button
              key={idx}
              className="ai-suggestion-chip"
              onClick={() => onSelectSuggestion?.(item)}
              type="button"
            >
              {item}
            </button>
          ))}
        </div>
      )} */}

      <div ref={bottomRef} />
    </div>
  );
};
