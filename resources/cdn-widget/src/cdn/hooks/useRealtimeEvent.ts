import { useEffect, useRef } from "react";
import { useRealtime } from "./useRealtime";
import type { RealtimeEventHandlers, RealtimeEventName } from "../types";

/**
 * Hook khai báo (declarative) đăng ký lắng nghe các sự kiện realtime một cách an toàn và tinh gọn.
 * Sử dụng Latest Ref Pattern để loại bỏ hoàn toàn Stale Closure mà không làm re-subscribe socket.
 * Tự động hủy đăng ký (cleanup) khi component unmount.
 *
 * @example
 * ```tsx
 * useRealtimeEvents({
 *   'orders.created': () => {
 *     // Tự động suy luận kiểu dữ liệu, không lo stale closure
 *   },
 *   'orders.updated': (payload) => {
 *     console.log(payload?.id);
 *   },
 * });
 * ```
 */
export function useRealtimeEvents(
  handlers: RealtimeEventHandlers,
  realtimeNameSpace: string,
  realtimeToken: string,
): void {
  const { addEventListener, removeEventListener } = useRealtime({
    realtimeNameSpace: realtimeNameSpace,
    realtimeToken: realtimeToken,
  });
  const handlersRef = useRef<RealtimeEventHandlers>(handlers);

  // Luôn cập nhật tham chiếu handlers mới nhất trong mỗi render cycle
  useEffect(() => {
    handlersRef.current = handlers;
  });

  const eventKeys = Object.keys(handlers).sort().join(",");

  useEffect(() => {
    const events = Object.keys(handlersRef.current) as RealtimeEventName[];

    const cleanups = events.map((event) => {
      const listener = (payload: unknown) => {
        const handler = handlersRef.current[event] as
          ((data: unknown) => void) | undefined;
        handler?.(payload);
      };

      addEventListener(event, listener);
      return () => {
        removeEventListener(event, listener);
      };
    });

    return () => {
      cleanups.forEach((cleanup) => cleanup());
    };
  }, [addEventListener, removeEventListener, eventKeys]);
}
