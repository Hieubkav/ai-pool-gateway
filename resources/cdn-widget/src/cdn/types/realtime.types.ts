import type {
  ChatData,
  ChatMessage,
  ChatUser,
  MessageRole,
} from "./widget.types";

export interface RealtimeEventPayloads {
  "chat-messages.created": {
    message: ChatMessage;
  };
  "chats.updated": {
    chat: ChatData;
  };
  "chats.typing": {
    chat_id: number;
    is_typing: boolean;
    role?: MessageRole;
    user?: ChatUser | null;
  };
}

export type RealtimeEventName = keyof RealtimeEventPayloads;

export type RealtimeEventHandlers = Partial<{
  [K in RealtimeEventName]: (payload: RealtimeEventPayloads[K]) => void;
}>;

export interface SRealtimePushOptions {
  skip?: boolean;
  rooms: string[];
}

export interface SRealtimeInstance {
  join(
    room: string,
    callback?: (status: "OK" | "ERR") => void,
  ): SRealtimeInstance;
  leave(room: string, callback?: () => void): SRealtimeInstance;
  on(
    event: RealtimeEventName,
    callback: (payload: unknown) => void,
  ): SRealtimeInstance;
  off(event: RealtimeEventName): SRealtimeInstance;
  push?(
    event: RealtimeEventName,
    options: SRealtimePushOptions,
    data: unknown,
  ): SRealtimeInstance;
  disconnect(): void;
}

export interface SRealtimeOptions {
  namespace: string;
  skipDomain: boolean;
  authEndpoint: string;
  authHeader: Record<string, string>;
  success: (realtime: SRealtimeInstance) => void;
  error?: () => void;
}

export interface SRealtimeConstructor {
  new (token: string, options: SRealtimeOptions): SRealtimeInstance;
}

declare global {
  interface Window {
    SRealtime: SRealtimeConstructor;
  }
}
