import { useState, useEffect, useCallback, useRef } from "react";
import type {
  ChatData,
  ChatMessage,
  ChatUser,
  TPagination,
  WidgetConfig,
} from "../types/widget.types";
import {
  sendChatMessage,
  fetchChatHistory,
  fetchCurrentUserProfile,
} from "../service/chat-api";
import { useChatRealtime } from "./useChatRealtime";
import { extractChatTakeoverUser, normalizeChatUser } from "../utils/chat-user";

const DEFAULT_GREETING =
  "Xin chào! 👋 Tôi là trợ lý AI thông minh. Rất vui được hỗ trợ bạn. Bạn cần tư vấn về thông tin gì hôm nay?";

const DEFAULT_AI_ERROR_MESSAGE =
  "Hiện trợ lý AI chưa trả lời được. Bạn vui lòng để lại số điện thoại, nhân viên sẽ liên hệ lại.";

const TYPING_EMIT_THROTTLE_MS = 1800;
const TYPING_IDLE_STOP_MS = 3000;
const REMOTE_TYPING_EXPIRY_MS = 4500;

function createWelcomeMessage(content: string): ChatMessage {
  return {
    role: "system",
    content,
    status: "sent",
    id: 0,
    created_at: new Date(),
    user_id: null,
    chat_id: null,
    token_used: null,
    files: [],
  };
}

function createLocalSystemMessage(content: string): ChatMessage {
  return {
    role: "system",
    content,
    status: "sent",
    id: null,
    created_at: new Date(),
    user_id: null,
    chat_id: null,
    token_used: null,
    files: [],
  };
}

function isSameUser(a: ChatUser | undefined, b: ChatUser): boolean {
  if (!a) return false;
  return (
    a.id === b.id && a.name === b.name && (a.avatar ?? "") === (b.avatar ?? "")
  );
}

export function useChat(config: WidgetConfig) {
  const {
    widgetId = "default",
    chatId: configChatId,
    code,
    role = "user",
    authToken,
    apiUrl,
    greeting = DEFAULT_GREETING,
    suggestions = [],
    persistSession = true,
    autoOpenDelay = 0,
    aiErrorBehavior = "phone",
    aiErrorMessage = DEFAULT_AI_ERROR_MESSAGE,
    realtimeNameSpace,
    realtimeToken,
    staffLabel,
    locked: configLocked,
    deferBotToRealtime = false,
  } = config;

  const [pagination, setPagination] = useState<TPagination | null>(null);
  const [isLoadingMore, setIsLoadingMore] = useState(false);
  const isLoadingMoreRef = useRef(false);

  // Lấy chatId ban đầu: ưu tiên config truyền lên, nếu không có thì tìm trong localStorage
  const getInitialChatId = (): number | undefined => {
    if (
      configChatId !== undefined &&
      configChatId !== null &&
      !isNaN(Number(configChatId))
    ) {
      return Number(configChatId);
    }
    if (persistSession && typeof window !== "undefined") {
      try {
        const stored = localStorage.getItem(`ai_chat_id_${widgetId}`);
        if (stored && !isNaN(Number(stored))) {
          return Number(stored);
        }
      } catch {
        // Ignore localStorage error
      }
    }
    return undefined;
  };

  const [activeChatId, setActiveChatId] = useState<number | undefined>(
    getInitialChatId,
  );

  const [fetchTargetChatId, setFetchTargetChatId] = useState<
    number | undefined
  >(getInitialChatId);

  const [messages, setMessages] = useState<ChatMessage[]>(() => [
    createWelcomeMessage(greeting),
  ]);

  const [isLoadingHistory, setIsLoadingHistory] = useState<boolean>(() =>
    Boolean(fetchTargetChatId),
  );

  const [isOpen, setIsOpen] = useState(false);
  const [unreadCount, setUnreadCount] = useState(0);
  const [isTyping, setIsTyping] = useState(false);
  const [isBotActive, setIsBotActive] = useState(true);
  const [customerName, setCustomerName] = useState("");
  const [assignedUser, setAssignedUser] = useState<ChatUser | null>(null);
  const [staffTypingUser, setStaffTypingUser] = useState<ChatUser | null>(null);
  const [usersById, setUsersById] = useState<Record<string, ChatUser>>({});
  const [currentSuggestions, setCurrentSuggestions] =
    useState<string[]>(suggestions);
  const [showPhone, setShowPhone] = useState(role === "user");
  const [typeInput, setTypeInput] = useState<string>("text");

  const abortControllerRef = useRef<AbortController | null>(null);
  const userCacheRef = useRef<Record<string, ChatUser>>({});
  const currentStaffProfileRef = useRef<ChatUser | null>(null);
  const isSyncingTakeoverRef = useRef(false);
  const remoteTypingTimerRef = useRef<number | null>(null);
  const typingIdleTimerRef = useRef<number | null>(null);
  const lastTypingPushAtRef = useRef(0);
  const isLocallyTypingRef = useRef(false);
  const deferPollTimerRef = useRef<number | null>(null);

  const stopDeferPolling = useCallback(() => {
    if (deferPollTimerRef.current !== null) {
      window.clearTimeout(deferPollTimerRef.current);
      deferPollTimerRef.current = null;
    }
  }, []);

  const activeChatIdRef = useRef(activeChatId);
  useEffect(() => {
    activeChatIdRef.current = activeChatId;
  }, [activeChatId]);

  const isBotActiveRef = useRef(isBotActive);
  useEffect(() => {
    isBotActiveRef.current = isBotActive;
  }, [isBotActive]);

  const isLoadingHistoryRef = useRef(isLoadingHistory);
  useEffect(() => {
    isLoadingHistoryRef.current = isLoadingHistory;
  }, [isLoadingHistory]);

  const configLockedRef = useRef(configLocked);
  useEffect(() => {
    configLockedRef.current = configLocked;
  }, [configLocked]);

  const assignedUserRef = useRef(assignedUser);
  useEffect(() => {
    assignedUserRef.current = assignedUser;
  }, [assignedUser]);

  // Keep a ref to track whether chat window is open inside async callbacks
  const isOpenRef = useRef(isOpen);
  useEffect(() => {
    isOpenRef.current = isOpen;
  }, [isOpen]);

  const cacheUser = useCallback(
    (
      rawUser: unknown,
      fallbackId?: number | string | null,
    ): ChatUser | null => {
      const normalized = normalizeChatUser(rawUser);
      if (!normalized) return null;
      const resolvedId = normalized.id ?? fallbackId;
      const finalUser: ChatUser =
        resolvedId != null ? { ...normalized, id: resolvedId } : normalized;
      if (resolvedId != null) {
        const key = String(resolvedId);
        if (!isSameUser(userCacheRef.current[key], finalUser)) {
          userCacheRef.current[key] = finalUser;
          setUsersById((prev) =>
            isSameUser(prev[key], finalUser)
              ? prev
              : { ...prev, [key]: finalUser },
          );
        }
      }
      return finalUser;
    },
    [],
  );

  const syncChatCustomerMeta = useCallback((chatData?: ChatData | null) => {
    if (!chatData) return;
    if (typeof chatData.name === "string") {
      setCustomerName(chatData.name.trim());
    } else if (chatData.name === null) {
      setCustomerName("");
    }
  }, []);

  const syncChatStateFromChatData = useCallback(
    (chatData?: ChatData | null) => {
      if (!chatData) return;
      syncChatCustomerMeta(chatData);
      if (typeof chatData.bot === "boolean") {
        setIsBotActive(chatData.bot);
        if (chatData.bot) {
          setAssignedUser(null);
          setStaffTypingUser(null);
          return;
        }
      }
      const takeoverUser = extractChatTakeoverUser(chatData);
      if (takeoverUser) {
        const cached = cacheUser(takeoverUser, chatData.user_id);
        setAssignedUser(cached ?? takeoverUser);
      } else if (chatData.user_id != null) {
        const cached = userCacheRef.current[String(chatData.user_id)];
        if (cached) setAssignedUser(cached);
      }
    },
    [cacheUser, syncChatCustomerMeta],
  );

  const syncUsersFromHistory = useCallback(
    (history: ChatMessage[]) => {
      let latestChatData: ChatData | undefined;
      for (const item of history) {
        if (item.user || item.user_id != null) {
          cacheUser(item.user, item.user_id);
        }
        if (item.chat?.data) {
          latestChatData = item.chat.data;
        }
      }
      if (latestChatData) {
        syncChatStateFromChatData(latestChatData);
      }
    },
    [cacheUser, syncChatStateFromChatData],
  );

  const clearRemoteTyping = useCallback(() => {
    if (remoteTypingTimerRef.current !== null) {
      window.clearTimeout(remoteTypingTimerRef.current);
      remoteTypingTimerRef.current = null;
    }
    setStaffTypingUser(null);
  }, []);

  const refreshTakeoverContext = useCallback(
    async (targetChatId: number) => {
      if (isSyncingTakeoverRef.current || !targetChatId) return;
      isSyncingTakeoverRef.current = true;
      try {
        const res = await fetchChatHistory({
          apiUrl,
          widgetId,
          code,
          chatId: targetChatId,
          authToken,
          page: 1,
          limit: 15,
        });
        if (activeChatIdRef.current !== targetChatId) return;
        if (res?.data && res.data.length > 0) {
          syncUsersFromHistory(res.data);
          // Bổ sung user vào các tin nhắn realtime vừa nhận trước khi fetch kịp
          setMessages((prev) =>
            prev.map((m) => {
              if (m.user_id != null && !normalizeChatUser(m.user)) {
                const cached = userCacheRef.current[String(m.user_id)];
                if (cached) return { ...m, user: { data: cached } };
              }
              return m;
            }),
          );
        }
      } catch {
        // Ignore silent sync error
      } finally {
        isSyncingTakeoverRef.current = false;
      }
    },
    [apiUrl, authToken, code, syncUsersFromHistory, widgetId],
  );

  // Khi widget chạy với role="system" (inbox nhân viên), lấy hồ sơ nhân viên đang đăng nhập
  useEffect(() => {
    if (role !== "system" || !authToken) return;
    let cancelled = false;
    void fetchCurrentUserProfile({ apiUrl, authToken }).then((profile) => {
      if (!cancelled && profile) {
        currentStaffProfileRef.current = profile;
        cacheUser(profile, profile.id);
      }
    });
    return () => {
      cancelled = true;
    };
  }, [apiUrl, authToken, cacheUser, role]);

  // Đồng bộ khi configChatId từ ngoài đổi (adjust state during render)
  const [prevConfigChatId, setPrevConfigChatId] = useState(configChatId);
  if (configChatId !== prevConfigChatId) {
    setPrevConfigChatId(configChatId);
    if (
      configChatId !== undefined &&
      configChatId !== null &&
      !isNaN(Number(configChatId))
    ) {
      const newChatId = Number(configChatId);
      setActiveChatId(newChatId);
      setFetchTargetChatId(newChatId);
      setPagination(null);
      setMessages([createWelcomeMessage(greeting)]);
      setCurrentSuggestions(suggestions);
      setIsTyping(false);
      setIsBotActive(true);
      setCustomerName("");
      setAssignedUser(null);
      setStaffTypingUser(null);
      setIsLoadingHistory(true);
    }
  }

  // Lưu activeChatId vào localStorage khi có giá trị
  useEffect(() => {
    if (persistSession && typeof window !== "undefined") {
      try {
        if (activeChatId !== undefined && !isNaN(activeChatId)) {
          localStorage.setItem(`ai_chat_id_${widgetId}`, String(activeChatId));
        }
      } catch {
        // Ignore
      }
    }
  }, [activeChatId, persistSession, widgetId]);

  const resolveUserFromCache = useCallback(
    (rawUser: unknown, userId?: number | null): ChatUser | null => {
      const cached = cacheUser(rawUser, userId);
      if (cached) return cached;
      if (userId != null) {
        const hit = userCacheRef.current[String(userId)];
        if (hit) return hit;
        if (
          assignedUserRef.current?.id != null &&
          String(assignedUserRef.current.id) === String(userId)
        ) {
          return assignedUserRef.current;
        }
      }
      return null;
    },
    [cacheUser],
  );

  const { emitTyping } = useChatRealtime({
    activeChatId,
    apiUrl,
    authToken,
    code,
    realtimeNameSpace,
    realtimeToken,
    setMessages,
    setIsTyping,
    resolveUser: resolveUserFromCache,
    onIncomingSystemMessage: (message) => {
      stopDeferPolling();
      clearRemoteTyping();
      if (message.chat?.data) {
        syncChatStateFromChatData(message.chat.data);
      }
      if (message.user_id != null) {
        const hydrated = resolveUserFromCache(message.user, message.user_id);
        if (hydrated) {
          if (!isBotActiveRef.current || !assignedUserRef.current) {
            setIsBotActive(false);
            setAssignedUser(hydrated);
          }
        } else if (activeChatIdRef.current) {
          void refreshTakeoverContext(activeChatIdRef.current);
        }
      }
    },
    onChatUpdated: (chat) => {
      syncChatCustomerMeta(chat);
      const nextBot = typeof chat.bot === "boolean" ? chat.bot : undefined;
      if (nextBot === true) {
        setIsBotActive(true);
        setAssignedUser(null);
        clearRemoteTyping();
        return;
      }

      if (nextBot === false) {
        setIsBotActive(false);
      }

      const inlineUser = extractChatTakeoverUser(chat);
      if (inlineUser) {
        const cached = cacheUser(inlineUser, chat.user_id);
        setAssignedUser(cached ?? inlineUser);
        return;
      }

      if (chat.user_id != null) {
        const cached = userCacheRef.current[String(chat.user_id)];
        if (cached) {
          setAssignedUser(cached);
        } else if (activeChatIdRef.current) {
          void refreshTakeoverContext(activeChatIdRef.current);
        }
      }
    },
    onTypingEvent: (payload) => {
      if (payload.role && payload.role === role) return;

      if (!payload.is_typing) {
        clearRemoteTyping();
        return;
      }

      let typingActor: ChatUser;
      if (role !== "system") {
        const incomingUser = cacheUser(payload.user, payload.user?.id);
        typingActor = incomingUser ??
          assignedUserRef.current ?? {
            name: staffLabel?.trim() || "Nhân viên tư vấn",
          };
        if (incomingUser) {
          setIsBotActive(false);
          if (incomingUser.name || incomingUser.avatar) {
            setAssignedUser(incomingUser);
          }
        }
      } else {
        typingActor = { name: "Khách hàng" };
      }

      setStaffTypingUser(typingActor);
      if (remoteTypingTimerRef.current !== null) {
        window.clearTimeout(remoteTypingTimerRef.current);
      }
      remoteTypingTimerRef.current = window.setTimeout(() => {
        remoteTypingTimerRef.current = null;
        setStaffTypingUser(null);
      }, REMOTE_TYPING_EXPIRY_MS);
    },
    onNewMessage: () => {
      if (!isOpenRef.current) {
        setUnreadCount((c) => c + 1);
      }
    },
  });

  // Dọn timer typing khi đổi chat hoặc unmount
  useEffect(() => {
    return () => {
      stopDeferPolling();
      if (remoteTypingTimerRef.current !== null) {
        window.clearTimeout(remoteTypingTimerRef.current);
        remoteTypingTimerRef.current = null;
      }
      if (typingIdleTimerRef.current !== null) {
        window.clearTimeout(typingIdleTimerRef.current);
        typingIdleTimerRef.current = null;
      }
      if (isLocallyTypingRef.current && activeChatId) {
        emitTyping({
          chat_id: activeChatId,
          is_typing: false,
          role,
        });
        isLocallyTypingRef.current = false;
      }
    };
  }, [activeChatId, emitTyping, role]);

  const notifyTyping = useCallback(
    (typing: boolean) => {
      const targetChatId = activeChatIdRef.current;
      if (!targetChatId) return;
      const isBotLocked =
        configLockedRef.current !== undefined
          ? configLockedRef.current
          : isBotActiveRef.current;
      if (typing && isBotLocked) return;

      const clearIdleTimer = () => {
        if (typingIdleTimerRef.current !== null) {
          window.clearTimeout(typingIdleTimerRef.current);
          typingIdleTimerRef.current = null;
        }
      };

      if (!typing) {
        clearIdleTimer();
        if (isLocallyTypingRef.current) {
          isLocallyTypingRef.current = false;
          lastTypingPushAtRef.current = 0;
          emitTyping({
            chat_id: targetChatId,
            is_typing: false,
            role,
          });
        }
        return;
      }

      const now = Date.now();
      if (
        !isLocallyTypingRef.current ||
        now - lastTypingPushAtRef.current >= TYPING_EMIT_THROTTLE_MS
      ) {
        isLocallyTypingRef.current = true;
        lastTypingPushAtRef.current = now;
        const senderUser =
          role === "system"
            ? (currentStaffProfileRef.current ??
              assignedUserRef.current ??
              undefined)
            : undefined;
        emitTyping({
          chat_id: targetChatId,
          is_typing: true,
          role,
          ...(senderUser ? { user: senderUser } : {}),
        });
      }

      clearIdleTimer();
      typingIdleTimerRef.current = window.setTimeout(() => {
        typingIdleTimerRef.current = null;
        if (isLocallyTypingRef.current && activeChatIdRef.current) {
          isLocallyTypingRef.current = false;
          lastTypingPushAtRef.current = 0;
          emitTyping({
            chat_id: activeChatIdRef.current,
            is_typing: false,
            role,
          });
        }
      }, TYPING_IDLE_STOP_MS);
    },
    [emitTyping, role],
  );

  useEffect(() => {
    const isBlocked = configLocked !== undefined ? configLocked : isBotActive;
    if (isBlocked && isLocallyTypingRef.current) {
      notifyTyping(false);
    }
  }, [configLocked, isBotActive, notifyTyping]);

  // Tải lịch sử từ server khi mới load vào có chatId hoặc khi đổi chatId từ bên ngoài
  useEffect(() => {
    abortControllerRef.current?.abort();
    if (!fetchTargetChatId) {
      return;
    }

    const controller = new AbortController();
    abortControllerRef.current = controller;

    fetchChatHistory({
      apiUrl,
      widgetId,
      code,
      chatId: fetchTargetChatId,
      authToken,
      signal: controller.signal,
      page: 1,
    })
      .then((res) => {
        const history = res?.data;
        setPagination(res?.pagination);
        syncUsersFromHistory(history);
        setMessages(
          history.length > 0 ? history : [createWelcomeMessage(greeting)],
        );
        if (history.length > 0 && role === "user") setCurrentSuggestions([]);
      })
      .catch((err) => {
        localStorage.removeItem(`ai_chat_id_${widgetId}`);
        setActiveChatId(undefined);
        if ((err as { name?: string })?.name === "AbortError") return;
        console.warn("[AIChatWidget] Không tải được lịch sử chat:", err);
      })
      .finally(() => setIsLoadingHistory(false));

    return () => controller.abort();
  }, [
    apiUrl,
    widgetId,
    code,
    fetchTargetChatId,
    authToken,
    greeting,
    role,
    syncUsersFromHistory,
  ]);

  // Handle auto open
  useEffect(() => {
    if (autoOpenDelay && autoOpenDelay > 0) {
      const timer = window.setTimeout(() => {
        setIsOpen(true);
      }, autoOpenDelay);
      return () => clearTimeout(timer);
    }
  }, [autoOpenDelay]);

  const openChat = useCallback(() => {
    setIsOpen(true);
    setUnreadCount(0);
  }, []);

  const closeChat = useCallback(() => {
    setIsOpen(false);
  }, []);

  const toggleChat = useCallback(() => {
    setIsOpen((prev) => {
      const next = !prev;
      if (next) setUnreadCount(0);
      return next;
    });
  }, []);

  const clearChat = useCallback(() => {
    const welcome = createWelcomeMessage(greeting);
    setMessages([welcome]);
    setPagination(null);
    setCurrentSuggestions(suggestions);
    setIsBotActive(true);
    setCustomerName("");
    setAssignedUser(null);
    clearRemoteTyping();
    if (persistSession && typeof window !== "undefined") {
      try {
        if (!configChatId) {
          localStorage.removeItem(`ai_chat_id_${widgetId}`);
          setActiveChatId(undefined);
          setFetchTargetChatId(undefined);
        }
      } catch {
        // Ignore
      }
    }
  }, [
    greeting,
    persistSession,
    suggestions,
    configChatId,
    widgetId,
    clearRemoteTyping,
  ]);

  const sendMessage = useCallback(
    async (text: string, images?: string | string[]) => {
      const isBotLocked =
        configLockedRef.current !== undefined
          ? configLockedRef.current
          : isBotActiveRef.current;
      if (
        role === "system" &&
        (isBotLocked || isLoadingHistoryRef.current || !activeChatIdRef.current)
      ) {
        return;
      }

      const trimmed = text.trim();
      const imgList = Array.isArray(images) ? images : images ? [images] : [];
      if (!trimmed && imgList.length === 0) return;

      notifyTyping(false);

      const optimisticStaff =
        role === "system" ? currentStaffProfileRef.current : null;
      const userMessage: ChatMessage = {
        role,
        content: trimmed,
        files: imgList.length > 0 ? imgList : [],
        status: "sending",
        created_at: new Date(),
        id: null,
        token_used: null,
        user_id:
          role === "system" && optimisticStaff?.id != null
            ? Number(optimisticStaff.id)
            : null,
        ...(optimisticStaff ? { user: { data: optimisticStaff } } : {}),
        chat_id: null,
      };

      // Hiển thị ngay tin nhắn vừa gửi; chỉ bật typing AI khi bot đang hoạt động
      setMessages((prev) => [...prev, userMessage]);
      setCurrentSuggestions([]);
      if (role === "user" && isBotActiveRef.current) {
        setIsTyping(true);
      }
      setTypeInput("text");

      // Dùng chung 1 controller cho khách hiện tại (bị huỷ khi đổi khách)
      if (
        !abortControllerRef.current ||
        abortControllerRef.current.signal.aborted
      ) {
        abortControllerRef.current = new AbortController();
      }

      let currentUserMsgObj = userMessage;
      const updateCurrentUserMessage = (patch: Partial<ChatMessage>) => {
        setMessages((prev) =>
          prev.map((m) => {
            if (m === currentUserMsgObj) {
              currentUserMsgObj = { ...m, ...patch };
              return currentUserMsgObj;
            }
            return m;
          }),
        );
      };

      let response: ChatMessage;
      try {
        response = await sendChatMessage({
          apiUrl,
          widgetId,
          chatId: activeChatId,
          code,
          role,
          authToken,
          message: trimmed,
          imageUrls: imgList,
        });

        if (response.user || response.user_id != null) {
          cacheUser(response.user, response.user_id);
        }
        if (response.chat?.data) {
          syncChatStateFromChatData(response.chat.data);
        }

        // 1. Cập nhật thành công cho tin nhắn vừa gửi
        updateCurrentUserMessage({
          status: "sent",
          ...response,
        });
      } catch (err: unknown) {
        if ((err as { name?: string })?.name === "AbortError") return;
        console.warn("[AIChatWidget] Gửi tin nhắn thất bại:", err);
        updateCurrentUserMessage({ status: "error" });
        setIsTyping(false);
        return;
      }

      // 2. Cập nhật activeChatId nếu BE trả về chatId mới (sẽ được lưu vào localStorage qua useEffect)
      if (response.chat_id && response.chat_id !== activeChatId) {
        setActiveChatId(response.chat_id);
      }

      // 3. Yêu cầu bot reply
      if (deferBotToRealtime && response.chat_id && response?.role === "user") {
        stopDeferPolling();
        setIsTyping(true);
        const targetChatId = response.chat_id;
        const afterMsgId = Number(response.id ?? 0);
        const startedAt = Date.now();
        const MAX_WAIT_MS = 25000;

        const pollForReply = async () => {
          if (activeChatIdRef.current !== targetChatId) {
            stopDeferPolling();
            return;
          }

          try {
            const hist = await fetchChatHistory({
              apiUrl,
              widgetId,
              code,
              chatId: targetChatId,
              authToken,
              page: 1,
              limit: 8,
            });
            const incomingReplies = (hist?.data ?? []).filter(
              (m) => m.role === "system" && Number(m.id ?? 0) > afterMsgId,
            );
            if (incomingReplies.length > 0) {
              syncUsersFromHistory(incomingReplies);
              setMessages((prev) => {
                const seenIds = new Set(
                  prev
                    .map((m) => m.id)
                    .filter((id): id is number => id != null),
                );
                const fresh = incomingReplies.filter(
                  (m) => m.id == null || !seenIds.has(m.id),
                );
                return fresh.length > 0 ? [...prev, ...fresh] : prev;
              });
              setIsTyping(false);
              stopDeferPolling();
              if (!isOpenRef.current) setUnreadCount((c) => c + 1);
              return;
            }
          } catch {
            // Bỏ qua lỗi poll tạm thời và thử lại
          }

          if (Date.now() - startedAt >= MAX_WAIT_MS) {
            stopDeferPolling();
            setIsTyping(false);
            const fallbackMsg =
              "Chưa nhận được phản hồi từ bot local (kiểm tra công tắc CF/Groq Bot trên trang /chat đã ĐANG BẬT chưa).";
            setMessages((prev) => [
              ...prev,
              createLocalSystemMessage(fallbackMsg),
            ]);
            return;
          }

          deferPollTimerRef.current = window.setTimeout(() => {
            void pollForReply();
          }, 1200);
        };

        deferPollTimerRef.current = window.setTimeout(() => {
          void pollForReply();
        }, 1200);
        return;
      }

      if (
        response.chat?.data?.bot &&
        response.chat_id &&
        response?.role === "user"
      ) {
        setIsTyping(true);
        const applyAiErrorFallback = () => {
          const content = aiErrorMessage.trim() || DEFAULT_AI_ERROR_MESSAGE;
          setMessages((prev) => [...prev, createLocalSystemMessage(content)]);
          if (aiErrorBehavior === "phone" && role === "user") {
            setShowPhone(true);
            setTypeInput("phone");
          }
        };

        try {
          const reply = await sendChatMessage({
            apiUrl,
            widgetId,
            chatId: response.chat_id,
            code,
            role: "system",
            authToken,
          });

          const replyText =
            typeof reply?.content === "string" ? reply.content.trim() : "";
          if (
            replyText &&
            (!reply.chat_id || reply.chat_id === response.chat_id)
          ) {
            setMessages((prev) => [...prev, reply]);
          } else {
            applyAiErrorFallback();
          }
        } catch (err) {
          if ((err as { name?: string })?.name === "AbortError") return;
          console.warn("[AIChatWidget] Bot reply thất bại:", err);
          applyAiErrorFallback();
        }
      }

      setIsTyping(false);
      if (!isOpenRef.current) setUnreadCount((c) => c + 1);
    },
    [
      apiUrl,
      widgetId,
      activeChatId,
      code,
      role,
      authToken,
      aiErrorBehavior,
      aiErrorMessage,
      cacheUser,
      deferBotToRealtime,
      notifyTyping,
      stopDeferPolling,
      syncChatStateFromChatData,
      syncUsersFromHistory,
    ],
  );

  const changeChatId = useCallback(
    (newId: number | undefined) => {
      setActiveChatId(newId);
      setFetchTargetChatId(newId);
      setPagination(null);
      setMessages([createWelcomeMessage(greeting)]);
      setCurrentSuggestions(suggestions);
      setIsTyping(false);
      setIsBotActive(true);
      setCustomerName("");
      setAssignedUser(null);
      clearRemoteTyping();
      if (newId) {
        setIsLoadingHistory(true);
      }
    },
    [greeting, suggestions, clearRemoteTyping],
  );

  const hasMore = Boolean(
    pagination && pagination.current_page < pagination.total_pages,
  );

  const loadMoreMessages = useCallback(async () => {
    if (isLoadingMoreRef.current || isLoadingHistory || !activeChatId) return;
    if (!pagination || pagination.current_page >= pagination.total_pages)
      return;

    const targetChatId = activeChatId;
    const nextPage = pagination.current_page + 1;

    isLoadingMoreRef.current = true;
    setIsLoadingMore(true);

    try {
      const res = await fetchChatHistory({
        apiUrl,
        widgetId,
        code,
        chatId: targetChatId,
        authToken,
        page: nextPage,
      });

      if (activeChatIdRef.current !== targetChatId) return;

      if (res?.data && res.data.length > 0) {
        syncUsersFromHistory(res.data);
        setMessages((prev) => {
          const existingIds = new Set(
            prev
              .map((m) => m.id)
              .filter((id): id is number => id !== null && id !== undefined),
          );
          const uniqueIncoming = res.data.filter(
            (m) =>
              m.id === null || m.id === undefined || !existingIds.has(m.id),
          );
          return [...uniqueIncoming, ...prev];
        });
      }

      if (res?.pagination) {
        setPagination(res.pagination);
      }
    } catch (err) {
      console.warn("[AIChatWidget] Không tải được thêm tin nhắn cũ:", err);
    } finally {
      isLoadingMoreRef.current = false;
      setIsLoadingMore(false);
    }
  }, [
    activeChatId,
    isLoadingHistory,
    pagination,
    apiUrl,
    widgetId,
    code,
    authToken,
    syncUsersFromHistory,
  ]);

  const changeTypePhone = () => {
    setShowPhone(false);
    setTypeInput("phone");
  };

  return {
    isOpen,
    unreadCount,
    isTyping,
    isBotActive,
    customerName,
    assignedUser,
    staffTypingUser,
    usersById,
    notifyTyping,
    isLoadingHistory,
    isLoadingMore,
    hasMore,
    pagination,
    loadMoreMessages,
    messages,
    suggestions: currentSuggestions,
    activeChatId,
    setChatId: changeChatId,
    openChat,
    closeChat,
    toggleChat,
    clearChat,
    sendMessage,
    setMessages,
    showPhone,
    setShowPhone,
    changeTypePhone,
    typeInput,
  };
}
