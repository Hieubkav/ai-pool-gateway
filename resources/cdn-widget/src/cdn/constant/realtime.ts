import type { RealtimeEventName } from "../types";

export const REALTIME_ROOMS = {
  CHATS: (chatId: number) => `chats.${chatId}`,
} as const;

export const REALTIME_EVENTS: readonly RealtimeEventName[] = [
  "chat-messages.created",
  "chats.updated",
  "chats.typing",
];
