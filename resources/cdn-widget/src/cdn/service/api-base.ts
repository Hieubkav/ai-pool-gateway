const SATEK_CRM_API_URL = "https://crm-api.satek.vn/v1";

function detectScriptApiUrl(): string | null {
  if (typeof document === "undefined" || typeof window === "undefined") {
    return null;
  }

  const candidates: HTMLScriptElement[] = [];
  const current = document.currentScript;

  if (current instanceof HTMLScriptElement && current.src) {
    candidates.push(current);
  }

  const queried = document.querySelectorAll<HTMLScriptElement>(
    'script[src*="widget.iife"], script[src*="ai-chat"], script[data-widget-id], script[data-code]',
  );
  for (let i = queried.length - 1; i >= 0; i -= 1) {
    if (queried[i]?.src) {
      candidates.push(queried[i]);
    }
  }

  for (const script of candidates) {
    try {
      const resolved = new URL(script.src, window.location.href);
      if (resolved.origin && resolved.origin !== "null") {
        return `${resolved.origin}/v1`;
      }
    } catch {
      // Ignore invalid script src
    }
  }

  return null;
}

const CAPTURED_SCRIPT_API_URL = detectScriptApiUrl();

export function isLocalGatewayCode(code?: string): boolean {
  return typeof code === "string" && code.trim().startsWith("cw_live_");
}

export function getDefaultApiUrl(code?: string): string {
  if (isLocalGatewayCode(code)) {
    if (CAPTURED_SCRIPT_API_URL) {
      return CAPTURED_SCRIPT_API_URL;
    }

    const detected = detectScriptApiUrl();
    if (detected) {
      return detected;
    }

    if (
      typeof window !== "undefined" &&
      window.location?.origin &&
      window.location.origin !== "null"
    ) {
      return `${window.location.origin}/v1`;
    }

    return "http://localhost/v1";
  }

  return SATEK_CRM_API_URL;
}
