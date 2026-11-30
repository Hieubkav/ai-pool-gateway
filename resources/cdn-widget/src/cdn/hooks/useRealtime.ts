import { useMemo } from "react";
import type {
  RealtimeEventName,
  RealtimeEventPayloads,
  SRealtimeInstance,
} from "../types";
import { REALTIME_EVENTS } from "../constant/realtime";
import { loadRealtimeScript } from "../service/realtime-loader";
import { getDefaultApiUrl } from "../service/api-base";

type JoinCallback = (status: "OK" | "ERR") => void;
type LeaveCallback = () => void;
type RealtimeCallback = (payload: unknown) => void;

export type RealtimeConnectOptions = {
  apiUrl?: string;
  authToken?: string;
  code?: string;
};

const listeners: Partial<Record<RealtimeEventName, RealtimeCallback[]>> = {};
let realtimeInstance: SRealtimeInstance | null = null;
let isConnecting = false;
const connectingRooms: Array<{
  room: string;
  callback?: JoinCallback;
}> = [];
const connectedRooms: string[] = [];

function buildAuthHeader(options?: RealtimeConnectOptions) {
  const authHeader: Record<string, string> = {};
  if (options?.authToken) {
    authHeader.Authorization = `Bearer ${options.authToken}`;
  }
  if (options?.code) {
    authHeader.code = options.code;
  }
  return authHeader;
}

function bindRealtimeEvents(realtime: SRealtimeInstance) {
  REALTIME_EVENTS.forEach((event) => {
    realtime.off(event).on(event, (payload) => {
      console.log("🔴 Realtime Event:", event);
      console.log("🔴 Payload:", payload);
      listeners[event]?.forEach((callback) => callback(payload));
    });
  });
}

function joinWithAck(
  realtime: SRealtimeInstance,
  room: string,
  callback?: JoinCallback,
) {
  // LOGIC: SRealtime join is a socket ack; connect() always leave().join(cb). Bare join() after connect is ignored.
  realtime.leave(room).join(room, (status: "OK" | "ERR") => {
    if (status === "OK") {
      if (!connectedRooms.includes(room)) {
        connectedRooms.push(room);
      }
    } else {
      console.warn(`[Realtime] ❌ Failed to join room: ${room}`);
    }
    callback?.(status);
  });
}

export function useRealtime({
  realtimeNameSpace,
  realtimeToken,
}: {
  realtimeNameSpace: string;
  realtimeToken: string;
}) {
  return useMemo(
    () => ({
      connect: async (rooms: string[], options?: RealtimeConnectOptions) => {
        if (realtimeInstance) {
          rooms.forEach((room) => joinWithAck(realtimeInstance!, room));
          return;
        }

        if (isConnecting) {
          rooms.forEach((room) => connectingRooms.push({ room }));
          return;
        }

        isConnecting = true;

        // Tự động tải thư viện SRealtime từ CDN nếu chưa có
        const isLoaded = await loadRealtimeScript();
        if (!isLoaded || !("SRealtime" in window) || !window.SRealtime) {
          isConnecting = false;
          console.warn("[Realtime] ❌ Thư viện SRealtime chưa sẵn sàng.");
          return;
        }

        const token = realtimeToken as string;
        const namespace = realtimeNameSpace as string;
        const apiBaseUrl = (options?.apiUrl || getDefaultApiUrl()).replace(
          /\/+$/,
          "",
        );

        if (namespace && token) {
          new window.SRealtime(token, {
            namespace,
            skipDomain: true,
            authEndpoint: `${apiBaseUrl}/broadcast/auth`,
            authHeader: buildAuthHeader(options),
            success: (realtime: SRealtimeInstance) => {
              realtimeInstance = realtime;
              isConnecting = false;
              bindRealtimeEvents(realtime);
              rooms.forEach((room) => joinWithAck(realtime, room));
              connectingRooms.forEach((item) => {
                joinWithAck(realtime, item.room, item.callback);
              });
              connectingRooms.splice(0);
            },
            error: () => {
              realtimeInstance = null;
              isConnecting = false;
              console.error("[Realtime] ❌ Connection failed");
            },
          });
        } else {
          isConnecting = false;
        }
      },
      disconnect: () => {
        if (realtimeInstance) {
          connectedRooms.forEach((room) => realtimeInstance?.leave(room));
          REALTIME_EVENTS.forEach((event) => realtimeInstance?.off(event));
          realtimeInstance.disconnect();

          connectedRooms.splice(0);
          realtimeInstance = null;
          isConnecting = false;
        }
      },
      joinRoom: (room: string, callback?: JoinCallback) => {
        if (!realtimeInstance) {
          connectingRooms.push({
            room,
            callback,
          });

          return false;
        }

        bindRealtimeEvents(realtimeInstance);
        joinWithAck(realtimeInstance, room, callback);
        return true;
      },
      leaveRoom: (room: string, callback?: LeaveCallback) => {
        for (let i = connectingRooms.length - 1; i >= 0; i -= 1) {
          if (connectingRooms[i]?.room === room) {
            connectingRooms.splice(i, 1);
          }
        }

        const connectedIndex = connectedRooms.indexOf(room);
        if (connectedIndex !== -1) {
          connectedRooms.splice(connectedIndex, 1);
        }

        if (!realtimeInstance) {
          return false;
        }

        if (callback) {
          realtimeInstance.leave(room, callback);
        } else {
          realtimeInstance.leave(room);
        }
        return true;
      },
      pushEvent: <K extends RealtimeEventName>(
        event: K,
        rooms: string[],
        data: RealtimeEventPayloads[K],
      ) => {
        if (!realtimeInstance?.push || rooms.length === 0) {
          return false;
        }
        realtimeInstance.push(event, { skip: true, rooms }, data);
        return true;
      },
      addEventListener: <K extends RealtimeEventName>(
        event: K,
        listener: (payload: RealtimeEventPayloads[K]) => void,
      ) => {
        if (!listeners[event]) {
          listeners[event] = [];
        }

        listeners[event]?.push(listener as RealtimeCallback);
      },
      removeEventListener: <K extends RealtimeEventName>(
        event: K,
        listener: (payload: RealtimeEventPayloads[K]) => void,
      ) => {
        if (listeners[event]) {
          listeners[event] = listeners[event]?.filter(
            (a) => a !== (listener as RealtimeCallback),
          );
        }
      },
    }),
    [],
  );
}
