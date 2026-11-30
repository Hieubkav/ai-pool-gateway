import React, { useEffect, useRef } from "react";

interface MessageSearchProps {
  query: string;
  onQueryChange: (value: string) => void;
  matchCount: number;
  activeIndex: number;
  onPrev: () => void;
  onNext: () => void;
  onClose?: () => void;
  autoFocus?: boolean;
}

export const MessageSearch: React.FC<MessageSearchProps> = ({
  query,
  onQueryChange,
  matchCount,
  activeIndex,
  onPrev,
  onNext,
  onClose,
  autoFocus = false,
}) => {
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (autoFocus) inputRef.current?.focus();
  }, [autoFocus]);

  const trimmed = query.trim();
  const countLabel = !trimmed
    ? ""
    : matchCount
      ? `${activeIndex + 1}/${matchCount}`
      : "0";

  return (
    <div className="ai-search" role="search">
      <div className="ai-search-field">
        <svg
          className="ai-search-icon"
          width="14"
          height="14"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="2.2"
          strokeLinecap="round"
          strokeLinejoin="round"
          aria-hidden="true"
        >
          <circle cx="11" cy="11" r="8" />
          <line x1="21" y1="21" x2="16.65" y2="16.65" />
        </svg>
        <input
          ref={inputRef}
          className="ai-search-input"
          type="search"
          value={query}
          onChange={(e) => onQueryChange(e.target.value)}
          placeholder="Tìm tin nhắn..."
          aria-label="Tìm tin nhắn"
          autoComplete="off"
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              if (e.shiftKey) onPrev();
              else onNext();
            } else if (e.key === "Escape") {
              e.preventDefault();
              onClose?.();
            }
          }}
        />
      </div>
      {countLabel ? (
        <span className="ai-search-count" aria-live="polite">
          {countLabel}
        </span>
      ) : null}
      <button
        type="button"
        className="ai-search-nav"
        onClick={onPrev}
        disabled={!matchCount}
        title="Tin khớp trước"
        aria-label="Tin khớp trước"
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
          <polyline points="18 15 12 9 6 15" />
        </svg>
      </button>
      <button
        type="button"
        className="ai-search-nav"
        onClick={onNext}
        disabled={!matchCount}
        title="Tin khớp sau"
        aria-label="Tin khớp sau"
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
          <polyline points="6 9 12 15 18 9" />
        </svg>
      </button>
      {onClose ? (
        <button
          type="button"
          className="ai-search-nav"
          onClick={onClose}
          title="Đóng tìm kiếm"
          aria-label="Đóng tìm kiếm"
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
      ) : null}
    </div>
  );
};
