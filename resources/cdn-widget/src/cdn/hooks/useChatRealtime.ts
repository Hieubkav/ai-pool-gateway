import { useEffect, useMemo, type Dispatch, type SetStateAction } from "react";
import type { ChatData, ChatMessage, ChatUser } from "../types/widget.types";
import type { RealtimeEventPayloads } from "../types/realtime.types";
import { useRealtime } from "./useRealtime";
import { useRealtimeEvents } from "./useRealtimeEvent";
import { REALTIME_ROOMS } from "../constant/realtime";
import { normalizeChatUser } from "../utils/chat-user";

export interface UseChatRealtimeOptions {
  activeChatId?: number;
  apiUrl?: string;
  authToken?: string;
  code?: string;
  realtimeNameSpace: string;
  realtimeToken: string;
  setMessages: Dispatch<SetStateAction<ChatMessage[]>>;
  setIsTyping?: Dispatch<SetStateAction<boolean>>;
  onNewMessage?: (message: ChatMessage) => void;
  onIncomingSystemMessage?: (message: ChatMessage) => void;
  onChatUpdated?: (chat: ChatData) => void;
  onTypingEvent?: (payload: RealtimeEventPayloads["chats.typing"]) => void;
  resolveUser?: (rawUser: unknown, userId?: number | null) => ChatUser | null;
}

function sameId(a: unknown, b: unknown): boolean {
  if (a == null || b == null) return false;
  return String(a) === String(b);
}

function asChatMessage(
  raw: ChatMessage,
  resolvedUser?: ChatUser | null,
): ChatMessage {
  const existingUser = normalizeChatUser(raw.user);
  return {
    ...raw,
    status: "sent",
    files: Array.isArray(raw.files) ? raw.files : [],
    created_at: raw.created_at ? new Date(raw.created_at) : new Date(),
    ...(resolvedUser && !existingUser ? { user: { data: resolvedUser } } : {}),
  };
}

function unwrapTypingPayload(
  raw: unknown,
): RealtimeEventPayloads["chats.typing"] | null {
  if (!raw || typeof raw !== "object") return null;
  const candidate =
    "data" in raw && raw.data && typeof raw.data === "object"
      ? (raw.data as Record<string, unknown>)
      : (raw as Record<string, unknown>);
  if (candidate.chat_id == null) return null;
  return {
    chat_id: Number(candidate.chat_id),
    is_typing: Boolean(candidate.is_typing),
    role:
      candidate.role === "user" || candidate.role === "system"
        ? candidate.role
        : undefined,
    user: normalizeChatUser(candidate.user),
  };
}

/**
 * Join `chats.{id}` and append incoming messages. Skip echoes of the local POST.
 */
export function useChatRealtime({
  activeChatId,
  apiUrl,
  authToken,
  code,
  realtimeNameSpace,
  realtimeToken,
  setMessages,
  setIsTyping,
  onNewMessage,
  onIncomingSystemMessage,
  onChatUpdated,
  onTypingEvent,
  resolveUser,
}: UseChatRealtimeOptions): {
  emitTyping: (payload: RealtimeEventPayloads["chats.typing"]) => boolean;
} {
  const { connect, joinRoom, leaveRoom, pushEvent } = useRealtime({
    realtimeNameSpace,
    realtimeToken,
  });

  useEffect(() => {
    if (!activeChatId || !realtimeNameSpace || !realtimeToken) return;

    const room = REALTIME_ROOMS.CHATS(Number(activeChatId));
    void connect([room], { apiUrl, authToken, code });
    joinRoom(room);

    return () => {
      leaveRoom(room);
    };
  }, [activeChatId, apiUrl, authToken, code, connect, joinRoom, leaveRoom, realtimeNameSpace, realtimeToken]);

  useRealtimeEvents(
    {
      "chat-messages.created": (payload) => {
        if (!payload || typeof payload !== "object") return;
        const incoming = payload.message;
        if (!incoming || !activeChatId) return;
        if (!sameId(incoming.chat_id, activeChatId)) return;

        const hydratedUser = resolveUser?.(incoming.user, incoming.user_id);
        const message = asChatMessage(incoming, hydratedUser);
        let appended = false;

        setMessages((prev) => {
          if (
            message.id != null &&
            prev.some((item) => sameId(item.id, message.id))
          ) {
            return prev;
          }

          const optimisticIndex = prev.findIndex(
            (item) =>
              item.id == null &&
              item.role === message.role &&
              item.content === message.content,
          );
          if (optimisticIndex >= 0) {
            const next = [...prev];
            next[optimisticIndex] = message;
            return next;
          }

          appended = true;
          return [...prev, message];
        });

        if (message.role === "system") {
          setIsTyping?.(false);
          onIncomingSystemMessage?.(message);
        }

        if (appended) onNewMessage?.(message);
      },
      "chats.updated": (payload) => {
        const chat = payload?.chat;
        if (!chat || !activeChatId || !sameId(chat.id, activeChatId)) return;
        onChatUpdated?.(chat);
      },
      "chats.typing": (rawPayload) => {
        const payload = unwrapTypingPayload(rawPayload);
        if (!payload || !activeChatId || !sameId(payload.chat_id, activeChatId))
          return;
        onTypingEvent?.(payload);
      },
    },
    realtimeNameSpace,
    realtimeToken,
  );

  return useMemo(
    () => ({
      emitTyping: (payload: RealtimeEventPayloads["chats.typing"]) => {
        if (!activeChatId) return false;
        const room = REALTIME_ROOMS.CHATS(Number(activeChatId));
        return pushEvent("chats.typing", [room], payload);
      },
    }),
    [activeChatId, pushEvent],
  );
}
