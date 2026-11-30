import { useCallback, useMemo, useState } from "react";
import type { ChatMessage } from "../types/widget.types";
import { fuzzyMatch } from "../utils/fuzzy";

export function messageKey(msg: ChatMessage, index: number): string {
  return msg.id != null ? String(msg.id) : `idx-${index}`;
}

function haystack(msg: ChatMessage): string {
  return `${msg.content ?? ""} ${(msg.files ?? []).join(" ")}`;
}

export function useMessageSearch(messages: ChatMessage[], chatId?: number) {
  const [open, setOpen] = useState(false);
  const [query, setQueryState] = useState("");
  const [pinnedKey, setPinnedKey] = useState<string | null>(null);
  const [seenChatId, setSeenChatId] = useState(chatId);

  if (chatId !== seenChatId) {
    setSeenChatId(chatId);
    setOpen(false);
    setQueryState("");
    setPinnedKey(null);
  }

  // ponytail: search currently loaded pages only; add API search if history is larger than the widget page
  const matches = useMemo(() => {
    const q = query.trim();
    if (!q) return [] as string[];
    const keys: string[] = [];
    for (let i = 0; i < messages.length; i++) {
      if (fuzzyMatch(q, haystack(messages[i]))) {
        keys.push(messageKey(messages[i], i));
      }
    }
    return keys;
  }, [messages, query]);

  const activeKey =
    pinnedKey && matches.includes(pinnedKey)
      ? pinnedKey
      : (matches[matches.length - 1] ?? null);

  const setQuery = useCallback((value: string) => {
    setQueryState(value);
    setPinnedKey(null);
  }, []);

  const go = useCallback(
    (dir: 1 | -1) => {
      if (!matches.length) return;
      const index = activeKey ? matches.indexOf(activeKey) : matches.length - 1;
      const next = (index + dir + matches.length) % matches.length;
      setPinnedKey(matches[next]);
    },
    [activeKey, matches],
  );

  const close = useCallback(() => {
    setOpen(false);
    setQueryState("");
    setPinnedKey(null);
  }, []);

  const toggle = useCallback(() => {
    setOpen((was) => !was);
    setQueryState("");
    setPinnedKey(null);
  }, []);

  const activeIndex = activeKey ? Math.max(0, matches.indexOf(activeKey)) : 0;

  return {
    open,
    query,
    setQuery,
    matchCount: matches.length,
    activeIndex,
    activeKey,
    hitKeys: matches,
    go,
    close,
    toggle,
  };
}
