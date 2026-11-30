const SATEK_REALTIME_SCRIPT_URL = "https://realtime.satek.vn/1.3/all.min.js";
const SATEK_REALTIME_SCRIPT_ID = "satek-realtime-sdk";

let loadingPromise: Promise<boolean> | null = null;

/**
 * Tự động tải thư viện SRealtime SDK từ CDN nếu trên website chưa có thẻ script.
 * Trả về Promise<boolean> cho biết thư viện đã sẵn sàng hay chưa.
 */
export function loadRealtimeScript(): Promise<boolean> {
  if (typeof window === "undefined" || typeof document === "undefined") {
    return Promise.resolve(false);
  }

  // 1. Nếu SDK đã có sẵn trên window (do trang web đã nhúng trước đó)
  if ("SRealtime" in window && window.SRealtime) {
    return Promise.resolve(true);
  }

  // 2. Nếu đang trong quá trình tải, trả về cùng một Promise để tránh nạp trùng
  if (loadingPromise) {
    return loadingPromise;
  }

  // 3. Kiểm tra xem thẻ script đã tồn tại trong DOM chưa
  const existingScript = document.getElementById(
    SATEK_REALTIME_SCRIPT_ID,
  ) as HTMLScriptElement | null;

  if (existingScript) {
    if ("SRealtime" in window && window.SRealtime) {
      return Promise.resolve(true);
    }
    loadingPromise = new Promise((resolve) => {
      existingScript.addEventListener("load", () => resolve(true), {
        once: true,
      });
      existingScript.addEventListener("error", () => resolve(false), {
        once: true,
      });
    });
    return loadingPromise;
  }

  // 4. Tạo và chèn thẻ script vào <head>
  loadingPromise = new Promise((resolve) => {
    const newScript = document.createElement("script");
    newScript.id = SATEK_REALTIME_SCRIPT_ID;
    newScript.src = SATEK_REALTIME_SCRIPT_URL;
    newScript.async = true;

    newScript.onload = () => {
      resolve(true);
    };

    newScript.onerror = () => {
      console.warn(
        `[Realtime] ❌ Không thể tải thư viện SRealtime từ CDN: ${SATEK_REALTIME_SCRIPT_URL}`,
      );
      loadingPromise = null;
      resolve(false);
    };

    document.head.appendChild(newScript);
  });

  return loadingPromise;
}

