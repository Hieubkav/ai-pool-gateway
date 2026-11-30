import React, { useState, useEffect } from "react";
import type { WidgetPosition } from "../types/widget.types";

interface ChatLauncherProps {
  isOpen: boolean;
  unreadCount: number;
  onClick: () => void;
  title?: string;
  color?: string;
  tooltipText?: string;
  tooltipDelay?: number;
  position?: WidgetPosition;
}

export const ChatLauncher: React.FC<ChatLauncherProps> = ({
  isOpen,
  unreadCount,
  onClick,
  title = "Chat với trợ lý AI",
  color,
  tooltipText,
  tooltipDelay,
  position = "bottom-right",
}) => {
  const [hasDismissed, setHasDismissed] = useState(false);
  const [timerFired, setTimerFired] = useState(false);

  useEffect(() => {
    // Nếu khung chat đang mở hoặc người dùng đã tắt tooltip thì không hẹn giờ
    if (isOpen || hasDismissed) {
      return;
    }

    // Delay mặc định là 10 giây (10000ms)
    const delay =
      tooltipDelay !== undefined && !isNaN(tooltipDelay)
        ? tooltipDelay <= 60
          ? tooltipDelay * 1000
          : tooltipDelay
        : 10000;

    if (delay <= 0) return;

    const timer = setTimeout(() => {
      setTimerFired(true);
    }, delay);

    return () => clearTimeout(timer);
  }, [isOpen, hasDismissed, tooltipDelay]);

  // Tooltip chỉ hiển thị khi timer đã chạy xong, khung chat đang đóng và người dùng chưa đóng tooltip
  const showTooltip = timerFired && !isOpen && !hasDismissed;

  const handleTooltipClick = () => {
    setHasDismissed(true);
    onClick();
  };

  const handleDismissTooltip = (e: React.MouseEvent) => {
    e.stopPropagation();
    setHasDismissed(true);
  };

  const messageText = tooltipText?.trim() || "Bạn có cần mình hỗ trợ gì không?";
  const positionClass =
    position === "bottom-left" ? "position-left" : "position-right";

  return (
    <div className={`ai-launcher-wrapper ${positionClass}`}>
      {showTooltip && (
        <div
          className="ai-launcher-tooltip"
          onClick={handleTooltipClick}
          role="status"
          aria-live="polite"
        >
          <span className="ai-launcher-tooltip-text">{messageText}</span>
          <button
            type="button"
            className="ai-launcher-tooltip-close"
            onClick={handleDismissTooltip}
            aria-label="Đóng thông báo"
            title="Đóng"
          >
            <svg
              width="14"
              height="14"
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
          <div className="ai-launcher-tooltip-arrow" />
        </div>
      )}

      <button
        className={`ai-launcher ${isOpen ? "open" : ""}`}
        style={{ background: color }}
        onClick={onClick}
        aria-label={isOpen ? "Đóng hộp thoại chat" : title}
        title={isOpen ? "Đóng" : title}
        type="button"
      >
        <div className="ai-launcher-icon">
          {isOpen ? (
            <svg
              width="24"
              height="24"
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
          ) : (
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2"
              strokeLinecap="round"
              strokeLinejoin="round"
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

        {!isOpen && unreadCount > 0 && (
          <span className="ai-launcher-badge">
            {unreadCount > 9 ? "9+" : unreadCount}
          </span>
        )}
      </button>
    </div>
  );
};
