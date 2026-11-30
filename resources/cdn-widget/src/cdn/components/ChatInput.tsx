import React, { useState, useRef, useEffect, useCallback } from "react";
import { uploadMedia } from "../service/file-api";

interface ChatInputProps {
  onSend: (message: string, images?: string | string[]) => void;
  onTypingChange?: (isTyping: boolean) => void;
  disabled?: boolean;
  locked?: boolean;
  lockedMessage?: React.ReactNode;
  placeholder?: string;
  apiUrl?: string;
  widgetId?: string;
  typeInput?: string;
}

export interface AttachedFileItem {
  id: string;
  url: string;
  name: string;
  size?: number;
  type?: string;
  isImage: boolean;
  isUploading: boolean;
}

export type AttachedImageItem = AttachedFileItem;

function isImageFile(typeOrName: string): boolean {
  if (typeOrName.startsWith("image/")) return true;
  return /\.(jpg|jpeg|png|gif|webp|svg|bmp|ico|avif)$/i.test(typeOrName);
}

function formatFileSize(bytes?: number): string {
  if (!bytes || bytes <= 0) return "";
  const units = ["B", "KB", "MB", "GB"];
  const i = Math.floor(Math.log(bytes) / Math.log(1024));
  return `${(bytes / Math.pow(1024, i)).toFixed(1)} ${units[i]}`;
}

function getFileExtension(filename: string): string {
  const parts = filename.split(".");
  if (parts.length > 1) {
    return parts.pop()!.toUpperCase().slice(0, 5);
  }
  return "FILE";
}

/**
 * Kiểm tra định dạng số điện thoại Việt Nam hợp lệ:
 * - 10 số di động bắt đầu bằng 0 (03, 05, 07, 08, 09)
 * - 11 số cố định bắt đầu bằng 02
 * - Định dạng quốc tế (+84 hoặc 84)
 * - Cho phép khoảng trắng, dấu chấm, dấu gạch nối, dấu ngoặc đơn
 */
function isValidVietnamesePhone(phone: string): boolean {
  if (!phone) return false;
  const cleaned = phone.trim().replace(/[\s.\-()]/g, "");
  return /^(?:\+?84|0)(?:[35789]\d{8}|2\d{9})$/.test(cleaned);
}

export const ChatInput: React.FC<ChatInputProps> = ({
  onSend,
  onTypingChange,
  disabled = false,
  locked = false,
  lockedMessage,
  placeholder = "Nhập tin nhắn của bạn...",
  apiUrl,
  widgetId,
  typeInput,
}) => {
  const [text, setText] = useState("");
  const [attachedFiles, setAttachedFiles] = useState<AttachedFileItem[]>([]);
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  const [phoneError, setPhoneError] = useState<string | null>(null);

  const phoneInputRef = useRef<HTMLInputElement>(null);

  const textareaRef = useRef<HTMLTextAreaElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const cameraInputRef = useRef<HTMLInputElement>(null);
  const menuContainerRef = useRef<HTMLDivElement>(null);

  // Theo dõi trạng thái gõ tiếng Việt / IME để tránh gửi nhầm hoặc dính chữ cuối
  const isComposingRef = useRef(false);
  const lastSubmitTimeRef = useRef(0);
  // Auto-resize textarea
  useEffect(() => {
    const el = textareaRef.current;
    if (!el) return;
    el.style.height = "auto";
    el.style.height = `${Math.min(el.scrollHeight, 100)}px`;
  }, [text]);

  // Focus khi chuyển sang chế độ nhập số điện thoại
  useEffect(() => {
    if (typeInput === "phone") {
      phoneInputRef.current?.focus();
    }
  }, [typeInput]);

  // Bot trả lời xong (hết disabled) thì focus lại ô nhập để khách gõ tiếp
  useEffect(() => {
    if (!disabled && !locked) {
      const t = setTimeout(() => {
        if (typeInput === "phone") phoneInputRef.current?.focus();
        else textareaRef.current?.focus();
      }, 50);
      return () => clearTimeout(t);
    }
  }, [disabled, locked, typeInput]);

  // Click outside and ESC listener to close action menu (Shadow DOM compatible via composedPath)
  useEffect(() => {
    if (!isMenuOpen) return;

    const handlePointerDown = (e: MouseEvent | TouchEvent) => {
      const path = e.composedPath ? e.composedPath() : [];
      if (
        menuContainerRef.current &&
        !path.includes(menuContainerRef.current)
      ) {
        setIsMenuOpen(false);
      }
    };

    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        setIsMenuOpen(false);
      }
    };

    document.addEventListener("mousedown", handlePointerDown);
    document.addEventListener("touchstart", handlePointerDown);
    document.addEventListener("keydown", handleKeyDown);

    return () => {
      document.removeEventListener("mousedown", handlePointerDown);
      document.removeEventListener("touchstart", handlePointerDown);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [isMenuOpen]);

  // Xử lý chọn nhiều tệp (ảnh, tài liệu, file...) & gọi API tải lên media
  const handleFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const fileList = e.target.files;
    if (!fileList || fileList.length === 0) return;

    const rawFiles = Array.from(fileList);

    // Bỏ qua tệp rỗng (0 bytes) nếu có
    const validFiles = rawFiles.filter((file) => file.size > 0);
    if (validFiles.length === 0) {
      alert("Tệp bạn chọn không có dữ liệu (0 bytes).");
      return;
    }

    // Kiểm tra dung lượng từng tệp <= 25MB
    const MAX_FILE_SIZE = 25 * 1024 * 1024;
    const oversizedFile = validFiles.find((file) => file.size > MAX_FILE_SIZE);
    if (oversizedFile) {
      alert(`Tệp "${oversizedFile.name}" vượt quá dung lượng cho phép (25MB).`);
      return;
    }

    // Tạo các mục xem trước tạm thời (Local Preview)
    const newItems: AttachedFileItem[] = validFiles.map((file) => {
      const isImg = isImageFile(file.type) || isImageFile(file.name);
      return {
        id: `${Date.now()}-${Math.random().toString(36).substring(2, 9)}`,
        url: isImg ? URL.createObjectURL(file) : "",
        name: file.name,
        size: file.size,
        type: file.type,
        isImage: isImg,
        isUploading: true,
      };
    });

    setAttachedFiles((prev) => [...prev, ...newItems]);
    setIsMenuOpen(false);
    e.target.value = "";

    try {
      // Gọi API tải lên danh sách tệp
      const uploadedUrls = await uploadMedia({
        files: validFiles,
        apiUrl,
        widgetId,
      });

      // Cập nhật lại đường dẫn URL chính thức từ server cho từng tệp
      setAttachedFiles((prev) =>
        prev.map((item) => {
          const index = newItems.findIndex((newItem) => newItem.id === item.id);
          if (index !== -1 && uploadedUrls[index]) {
            return {
              ...item,
              url: uploadedUrls[index],
              isUploading: false,
            };
          }
          if (index === 0 && uploadedUrls[0]) {
            return {
              ...item,
              url: uploadedUrls[0],
              isUploading: false,
            };
          }
          return item;
        }),
      );
    } catch (error) {
      console.warn("[AIChatWidget] Upload media error:", error);
      alert(
        (error as Error)?.message ||
          "Tải tệp lên máy chủ thất bại. Vui lòng thử lại!",
      );
      // Xoá các mục tải lên thất bại khỏi danh sách
      const failedIds = new Set(newItems.map((n) => n.id));
      setAttachedFiles((prev) =>
        prev.filter((item) => !failedIds.has(item.id)),
      );
    } finally {
      setTimeout(() => textareaRef.current?.focus(), 50);
    }
  };

  const handleRemoveFile = useCallback((id: string) => {
    setAttachedFiles((prev) => {
      const target = prev.find((item) => item.id === id);
      if (target?.url && target.url.startsWith("blob:")) {
        try {
          URL.revokeObjectURL(target.url);
        } catch {
          // ignore
        }
      }
      return prev.filter((item) => item.id !== id);
    });
  }, []);

  const isAnyUploading = attachedFiles.some((f) => f.isUploading);

  const handleSubmit = (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    if (locked || isAnyUploading) return;

    // Đánh dấu thời điểm submit để ngăn bộ gõ IME flush lại từ cuối vào input
    lastSubmitTimeRef.current = Date.now();
    isComposingRef.current = false;

    // Cấm enter 2 lần liên tiếp: gộp nhiều xuống dòng thành 1
    const trimmed = text.replace(/\n{2,}/g, "\n").trim();

    // Bắt buộc nhập đúng định dạng số điện thoại khi ở chế độ phone
    if (typeInput === "phone") {
      if (!trimmed) {
        setPhoneError("Vui lòng nhập số điện thoại di động");
        phoneInputRef.current?.focus();
        return;
      }
      if (!isValidVietnamesePhone(trimmed)) {
        setPhoneError("Số điện thoại di động không đúng");
        phoneInputRef.current?.focus();
        return;
      }
    }

    if ((!trimmed && attachedFiles.length === 0) || disabled) return;

    setPhoneError(null);
    onTypingChange?.(false);
    const urls = attachedFiles.map((f) => f.url).filter(Boolean);
    onSend(trimmed, urls.length > 0 ? urls : undefined);

    if (textareaRef.current) {
      textareaRef.current.value = "";
    }
    if (phoneInputRef.current) {
      phoneInputRef.current.value = "";
    }
    setText("");
    setAttachedFiles([]);
    setIsMenuOpen(false);

    requestAnimationFrame(() => {
      if (textareaRef.current) {
        textareaRef.current.style.height = "auto";
        textareaRef.current.focus();
        return;
      }
      phoneInputRef.current?.focus();
    });
  };

  const handleCompositionStart = () => {
    isComposingRef.current = true;
  };

  const handleCompositionEnd = () => {
    // Trì hoãn nhỏ để phím Enter kết thúc gõ dấu không bị gửi nhầm
    setTimeout(() => {
      isComposingRef.current = false;
    }, 50);
  };

  const handleTextChange = (e: React.ChangeEvent<HTMLTextAreaElement>) => {
    // Chặn hiện tượng IME / UniKey flush lại từ cuối vào ô input rỗng ngay sau khi submit
    if (Date.now() - lastSubmitTimeRef.current < 120) {
      if (textareaRef.current) textareaRef.current.value = "";
      setText("");
      return;
    }
    const nextValue = e.target.value;
    setText(nextValue);
    onTypingChange?.(nextValue.trim().length > 0);
  };

  const handlePhoneChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    if (Date.now() - lastSubmitTimeRef.current < 120) {
      if (phoneInputRef.current) phoneInputRef.current.value = "";
      setText("");
      return;
    }
    const nextValue = e.target.value;
    setText(nextValue);
    if (phoneError) setPhoneError(null);
    onTypingChange?.(nextValue.trim().length > 0);
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLTextAreaElement>) => {
    // Bỏ qua nếu đang trong quá trình gõ dấu tiếng Việt (IME composition)
    if (
      isComposingRef.current ||
      e.nativeEvent.isComposing ||
      e.keyCode === 229
    ) {
      return;
    }

    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      handleSubmit();
    }
  };

  const handlePhoneKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (
      isComposingRef.current ||
      e.nativeEvent.isComposing ||
      e.keyCode === 229
    ) {
      return;
    }

    if (e.key === "Enter") {
      e.preventDefault();
      handleSubmit();
    }
  };

  const handleInputFocus = () => {
    if (typeof window !== "undefined") {
      // Giữ trang ngoài cố định ở đỉnh (0, 0), tránh Safari tự ý cuộn window làm trôi widget chat
      window.scrollTo(0, 0);
      if (document.body) {
        document.body.scrollTop = 0;
      }
      setTimeout(() => {
        window.scrollTo(0, 0);
      }, 100);
      setTimeout(() => {
        window.scrollTo(0, 0);
      }, 300);
    }
  };

  const hasContent = Boolean(text.trim() || attachedFiles.length > 0);

  return (
    <div className={`ai-input-area${locked ? " ai-input-area-locked" : ""}`}>
      {/* Danh sách thumbnail & tệp xem trước trước khi gửi */}
      {!locked && attachedFiles.length > 0 && (
        <div className="ai-attachments-container">
          <div className="ai-attachments-list">
            {attachedFiles.map((item) => (
              <div key={item.id} className="ai-attachment-item">
                {item.isImage ? (
                  <div className="ai-attachment-thumb-wrap">
                    <img
                      src={item.url}
                      alt={item.name || "Ảnh xem trước"}
                      className={`ai-attachment-thumb ${item.isUploading ? "uploading" : ""}`}
                    />
                    {/* Overlay loading khi đang upload */}
                    {item.isUploading ? (
                      <div className="ai-attachment-loading-overlay">
                        <div className="ai-attachment-spinner" />
                      </div>
                    ) : (
                      <button
                        type="button"
                        className="ai-attachment-remove"
                        onClick={() => handleRemoveFile(item.id)}
                        title={`Xoá ảnh "${item.name}"`}
                        aria-label="Xoá ảnh đính kèm"
                      >
                        <svg
                          width="12"
                          height="12"
                          viewBox="0 0 24 24"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2.5"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                        >
                          <line x1="18" y1="6" x2="6" y2="18" />
                          <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                      </button>
                    )}
                  </div>
                ) : (
                  <div
                    className={`ai-attachment-file-card ${item.isUploading ? "uploading" : ""}`}
                  >
                    <div className="ai-attachment-file-badge">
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
                      <span className="ai-attachment-ext-tag">
                        {getFileExtension(item.name)}
                      </span>
                    </div>
                    <div className="ai-attachment-file-details">
                      <span
                        className="ai-attachment-file-name"
                        title={item.name}
                      >
                        {item.name}
                      </span>
                      <span className="ai-attachment-file-size">
                        {item.size ? formatFileSize(item.size) : ""}
                      </span>
                    </div>
                    {item.isUploading ? (
                      <div className="ai-attachment-file-spinner" />
                    ) : (
                      <button
                        type="button"
                        className="ai-attachment-file-remove"
                        onClick={() => handleRemoveFile(item.id)}
                        title={`Xoá tệp "${item.name}"`}
                        aria-label="Xoá tệp đính kèm"
                      >
                        <svg
                          width="12"
                          height="12"
                          viewBox="0 0 24 24"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2.5"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                        >
                          <line x1="18" y1="6" x2="6" y2="18" />
                          <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                      </button>
                    )}
                  </div>
                )}
              </div>
            ))}
          </div>

          <div className="ai-attachment-status-bar">
            <span
              className={`ai-attachment-sub ${isAnyUploading ? "loading" : "ready"}`}
            >
              {isAnyUploading
                ? "Đang tải tệp lên máy chủ..."
                : `${attachedFiles.length} tệp đã sẵn sàng để gửi`}
            </span>
          </div>
        </div>
      )}

      {!locked && typeInput === "phone" && phoneError && (
        <div className="ai-phone-warning" role="alert">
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
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          <span className="ai-phone-warning-text">{phoneError}</span>
        </div>
      )}

      {locked ? (
        <div className="ai-input-locked-bar" role="status" aria-live="polite">
          <svg
            className="ai-input-locked-icon"
            width="15"
            height="15"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
          >
            <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
          </svg>
          <span className="ai-input-locked-text">
            {lockedMessage || "AI đang bật · Tiếp quản để trả lời"}
          </span>
        </div>
      ) : (
        <form
          className={`ai-input-wrapper ${typeInput === "phone" && phoneError ? "has-error" : ""}`}
          onSubmit={handleSubmit}
        >
          {/* Nút dấu cộng (+) và Action Menu phong cách ChatGPT */}
          <div className="ai-action-btn-container" ref={menuContainerRef}>
            {/* <button
            type="button"
            className={`ai-action-btn ${isMenuOpen ? "active" : ""}`}
            onClick={() => setIsMenuOpen((prev) => !prev)}
            aria-label="Thêm hình ảnh hoặc tệp"
            title="Thêm đính kèm"
            disabled={disabled || isAnyUploading}
          >
            <svg
              width="20"
              height="20"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2.2"
              strokeLinecap="round"
              strokeLinejoin="round"
              className="ai-plus-icon"
            >
              <line x1="12" y1="5" x2="12" y2="19" />
              <line x1="5" y1="12" x2="19" y2="12" />
            </svg>
          </button> */}

            {/* Action Popover Menu */}
            {isMenuOpen && (
              <div className="ai-action-menu" role="menu">
                <button
                  type="button"
                  className="ai-menu-item"
                  onClick={() => fileInputRef.current?.click()}
                  role="menuitem"
                >
                  <div className="ai-menu-item-icon">
                    <svg
                      width="18"
                      height="18"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="2"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                    >
                      <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                    </svg>
                  </div>
                  <div className="ai-menu-item-text">
                    <span className="ai-menu-item-title">
                      Thêm ảnh &amp; tệp
                    </span>
                    <span className="ai-menu-item-desc">
                      Tải nhiều ảnh, tài liệu hoặc tệp từ thiết bị
                    </span>
                  </div>
                </button>

                <button
                  type="button"
                  className="ai-menu-item"
                  onClick={() => cameraInputRef.current?.click()}
                  role="menuitem"
                >
                  <div className="ai-menu-item-icon">
                    <svg
                      width="18"
                      height="18"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="2"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                    >
                      <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" />
                      <circle cx="12" cy="13" r="4" />
                    </svg>
                  </div>
                  <div className="ai-menu-item-text">
                    <span className="ai-menu-item-title">Chụp ảnh</span>
                    <span className="ai-menu-item-desc">
                      Sử dụng máy ảnh thiết bị
                    </span>
                  </div>
                </button>
              </div>
            )}

            {/* Hidden file inputs — fileInputRef cho phép chọn tất cả các loại tệp */}
            <input
              ref={fileInputRef}
              type="file"
              multiple
              style={{ display: "none" }}
              onChange={handleFileChange}
            />
            <input
              ref={cameraInputRef}
              type="file"
              accept="image/*"
              capture="environment"
              style={{ display: "none" }}
              onChange={handleFileChange}
            />
          </div>
          {typeInput === "phone" ? (
            <input
              ref={phoneInputRef}
              type="tel"
              className="ai-textarea"
              value={text}
              onChange={handlePhoneChange}
              onFocus={handleInputFocus}
              onBlur={() => onTypingChange?.(false)}
              onCompositionStart={handleCompositionStart}
              onCompositionEnd={handleCompositionEnd}
              onKeyDown={handlePhoneKeyDown}
              placeholder="Nhập số điện thoại di động (VD: 0912345678)"
              disabled={disabled || isAnyUploading}
              aria-label="Số điện thoại di động"
            />
          ) : (
            <textarea
              ref={textareaRef}
              className="ai-textarea"
              value={text}
              onChange={handleTextChange}
              onFocus={handleInputFocus}
              onBlur={() => onTypingChange?.(false)}
              onCompositionStart={handleCompositionStart}
              onCompositionEnd={handleCompositionEnd}
              onKeyDown={handleKeyDown}
              placeholder={placeholder}
              rows={1}
              disabled={disabled || isAnyUploading}
              aria-label="Nội dung tin nhắn"
            />
          )}

          <button
            className="ai-send-btn"
            type="submit"
            disabled={
              typeInput === "phone"
                ? disabled || isAnyUploading
                : !hasContent || disabled || isAnyUploading
            }
            aria-label="Gửi tin nhắn"
            title={isAnyUploading ? "Đang tải tệp..." : "Gửi"}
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
              <line x1="22" y1="2" x2="11" y2="13" />
              <polygon points="22 2 15 22 11 13 2 9 22 2" />
            </svg>
          </button>
        </form>
      )}

      <div className="ai-footer-note">
        <a href="https://satek.vn" target="_blank" rel="noopener noreferrer">
          Powered by Satek AI
        </a>
      </div>
    </div>
  );
};
