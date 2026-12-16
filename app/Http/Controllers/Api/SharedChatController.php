<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\WidgetClient;
use App\Services\Cloudflare\CfGatewayService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SharedChatController extends Controller
{
    private const HISTORY_CONTEXT_MESSAGES = 20;

    /**
     * Return Satek-compatible chatbox configuration for the CDN widget.
     */
    public function config(Request $request): JsonResponse
    {
        $widget = $this->resolveWidget($request);
        if ($widget instanceof JsonResponse) {
            return $widget;
        }

        $payload = $widget->resolvedChatboxConfig();
        $payload['realtime'] = [
            'namespace' => '',
            'token' => '',
        ];

        $chatId = $request->query('chat_id');
        if (is_numeric($chatId) && (int) $chatId > 0) {
            $chat = Chat::query()
                ->where('id', (int) $chatId)
                ->where('widget_client_id', $widget->id)
                ->first();
            $payload['chat'] = $chat ? ['data' => $chat->toApiArray()] : null;
        }

        return response()->json([
            'data' => $payload,
        ]);
    }

    /**
     * Paginate messages for an existing chat session (descending by default for CDN history loader).
     */
    public function messages(Request $request, int $chatId): JsonResponse
    {
        $widget = $this->resolveWidget($request);
        if ($widget instanceof JsonResponse) {
            return $widget;
        }

        $chat = Chat::query()
            ->where('id', $chatId)
            ->where('widget_client_id', $widget->id)
            ->first();

        if (! $chat) {
            return response()->json(['message' => 'Cuộc hội thoại không tồn tại.'], 404);
        }

        $limit = max(1, min(100, (int) $request->query('limit', 15)));
        $orderBy = in_array($request->query('orderBy'), ['id', 'created_at'], true)
            ? (string) $request->query('orderBy')
            : 'id';
        $sortedBy = strtolower((string) $request->query('sortedBy', 'desc')) === 'asc' ? 'asc' : 'desc';

        $paginator = $chat->messages()
            ->orderBy($orderBy, $sortedBy)
            ->paginate($limit);

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (ChatMessage $message) => $message->toApiArray($chat))
                ->values()
                ->all(),
            'meta' => [
                'pagination' => [
                    'total' => $paginator->total(),
                    'count' => $paginator->count(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                    'total_pages' => max(1, $paginator->lastPage()),
                    'links' => [],
                ],
            ],
        ]);
    }

    /**
     * Save customer message (`role=user`) or generate AI reply (`role=system`) for a chat session.
     */
    public function storeMessage(Request $request, int $chatId, CfGatewayService $gateway): JsonResponse
    {
        $widget = $this->resolveWidget($request);
        if ($widget instanceof JsonResponse) {
            return $widget;
        }

        $validator = Validator::make($request->all(), [
            'role' => ['required', 'string', 'in:user,system'],
            'content' => ['nullable', 'string', 'max:8000'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['string', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $validated = $validator->validated();
        $role = $validated['role'];
        $content = trim((string) ($validated['content'] ?? ''));
        $files = array_values(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : '', (array) ($validated['files'] ?? [])),
            fn (string $url) => $url !== '',
        ));

        if ($role === 'user') {
            return $this->handleUserMessage($widget, $chatId, $content, $files);
        }

        return $this->handleSystemAiReply($widget, $chatId, $gateway);
    }

    /**
     * Handle optional image uploads from the widget's paperclip button.
     */
    public function uploadMedia(Request $request): JsonResponse
    {
        $widget = $this->resolveWidgetForMedia($request);
        if (! $widget) {
            return response()->json(['message' => 'Domain hoặc widget không được phép tải tệp.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'files' => ['required', 'array', 'min:1', 'max:5'],
            'files.*' => ['required', 'file', 'image', 'max:5120'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $subdir = 'uploads/chat-media/'.now()->format('Y-m');
        $targetDir = public_path($subdir);
        File::ensureDirectoryExists($targetDir);

        $uploaded = [];
        foreach ($request->file('files', []) as $file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = Str::random(24).'.'.$ext;
            $file->move($targetDir, $filename);
            $uploaded[] = [
                'url' => asset($subdir.'/'.$filename),
            ];
        }

        return response()->json(['data' => $uploaded], 201);
    }

    /**
     * @param  list<string>  $files
     */
    private function handleUserMessage(WidgetClient $widget, int $chatId, string $content, array $files): JsonResponse
    {
        if ($content === '' && $files === []) {
            return response()->json(['message' => 'Nội dung tin nhắn không được để trống.'], 422);
        }

        $chat = $this->resolveOrCreateChat($widget, $chatId);
        if (! $chat) {
            return response()->json(['message' => 'Cuộc hội thoại không tồn tại.'], 404);
        }

        $normalizedPhone = $this->extractVietnamesePhone($content);
        if ($normalizedPhone !== null && ! $chat->phone) {
            $chat->forceFill(['phone' => $normalizedPhone])->save();
        }

        $message = ChatMessage::query()->create([
            'chat_id' => $chat->id,
            'role' => 'user',
            'content' => $content,
            'files' => $files,
            'token_used' => 0,
        ]);

        return response()->json([
            'data' => $message->toApiArray($chat),
        ], 201);
    }

    private function handleSystemAiReply(WidgetClient $widget, int $chatId, CfGatewayService $gateway): JsonResponse
    {
        $chat = Chat::query()
            ->where('id', $chatId)
            ->where('widget_client_id', $widget->id)
            ->first();

        if (! $chat) {
            return response()->json(['message' => 'Cuộc hội thoại không tồn tại.'], 404);
        }

        if (! $chat->bot) {
            return response()->json(['message' => 'Bot đang tạm tắt cho cuộc hội thoại này.'], 409);
        }

        $cache = $this->cache();
        $now = CarbonImmutable::now('UTC');
        $dailyKey = "cf_widget:daily:{$widget->id}:{$now->toDateString()}";

        if ($widget->daily_limit > 0) {
            $usedToday = (int) $cache->get($dailyKey, 0);
            if ($usedToday >= $widget->daily_limit) {
                return response()->json([
                    'message' => 'Website này đã đạt giới hạn lượt chat trong ngày.',
                ], 429);
            }
        }

        $llmMessages = $this->buildLlmMessages($widget, $chat);
        if ($llmMessages === []) {
            return response()->json(['message' => 'Chưa có nội dung hội thoại để AI phản hồi.'], 422);
        }

        $result = $gateway->chatCompletions(
            payload: [
                'model' => config('cloudflare.default_model'),
                'messages' => $llmMessages,
                'reasoning_effort' => $widget->reasoning_effort ?: config('cloudflare.default_reasoning_effort', 'low'),
            ],
            widgetClient: $widget,
            sessionKey: "widget:{$widget->id}:chat:{$chat->id}",
        );

        $reply = trim((string) ($result['data']['choices'][0]['message']['content'] ?? ''));

        if (! $result['ok'] || $reply === '') {
            $chatbox = $widget->resolvedChatboxConfig();
            $errorBehavior = (string) ($chatbox['aiErrorBehavior'] ?? 'message');
            $configuredErrorMsg = trim((string) ($chatbox['aiErrorMessage'] ?? ''));

            if ($errorBehavior === 'message' && $configuredErrorMsg !== '') {
                $fallbackMessage = ChatMessage::query()->create([
                    'chat_id' => $chat->id,
                    'role' => 'system',
                    'content' => $configuredErrorMsg,
                    'files' => [],
                    'token_used' => 0,
                ]);

                return response()->json([
                    'data' => $fallbackMessage->toApiArray($chat),
                ], 201);
            }

            $errorMsg = $result['data']['error']['message'] ?? 'Không thể kết nối AI lúc này.';

            return response()->json([
                'message' => $errorMsg,
            ], $result['status'] >= 400 ? $result['status'] : 502);
        }

        $cache->add($dailyKey, 0, $now->addDay()->startOfDay());
        $cache->increment($dailyKey);

        $widget->forceFill([
            'request_count' => $widget->request_count + 1,
            'last_used_at' => $now,
        ])->save();

        $tokensUsed = (int) ($result['data']['usage']['total_tokens'] ?? 0);

        $aiMessage = ChatMessage::query()->create([
            'chat_id' => $chat->id,
            'role' => 'system',
            'content' => $reply,
            'files' => [],
            'token_used' => $tokensUsed,
        ]);

        return response()->json([
            'data' => $aiMessage->toApiArray($chat),
        ], 201);
    }

    private function resolveOrCreateChat(WidgetClient $widget, int $chatId): ?Chat
    {
        if ($chatId > 0) {
            return Chat::query()
                ->where('id', $chatId)
                ->where('widget_client_id', $widget->id)
                ->first();
        }

        return Chat::query()->create([
            'widget_client_id' => $widget->id,
            'bot' => true,
        ]);
    }

    /**
     * Build OpenAI-compatible conversation turns from widget system prompt and recent history.
     *
     * @return list<array{role: string, content: string}>
     */
    private function buildLlmMessages(WidgetClient $widget, Chat $chat): array
    {
        $messages = [];
        $systemPrompt = trim((string) $widget->system_prompt);
        if ($systemPrompt !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => $systemPrompt,
            ];
        }

        $history = $chat->messages()
            ->orderByDesc('id')
            ->limit(self::HISTORY_CONTEXT_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        foreach ($history as $item) {
            $text = trim((string) $item->content);
            $files = is_array($item->files) ? $item->files : [];
            if ($files !== []) {
                $attachmentNote = '[Hình ảnh đính kèm: '.implode(', ', $files).']';
                $text = $text !== '' ? $text."\n".$attachmentNote : $attachmentNote;
            }

            if ($text === '') {
                continue;
            }

            $messages[] = [
                'role' => $item->role === 'system' ? 'assistant' : 'user',
                'content' => $text,
            ];
        }

        return $messages;
    }

    private function resolveWidget(Request $request): WidgetClient|JsonResponse
    {
        $code = trim((string) (
            $request->header('code')
            ?: $request->header('X-Widget-Code')
            ?: $request->input('code')
            ?: $request->query('code')
        ));

        if ($code === '') {
            return response()->json(['message' => 'Thiếu mã widget (code).'], 401);
        }

        $widget = WidgetClient::query()->where('site_code', $code)->first();
        if (! $widget || ! $widget->is_active) {
            return response()->json(['message' => 'Mã widget không hợp lệ hoặc đã bị tạm tắt.'], 401);
        }

        if (! $this->isRequestDomainAuthorized($request, $widget)) {
            return response()->json(['message' => 'Domain này chưa được cấp phép sử dụng mã widget.'], 403);
        }

        return $widget;
    }

    private function resolveWidgetForMedia(Request $request): ?WidgetClient
    {
        $code = trim((string) ($request->header('code') ?: $request->header('X-Widget-Code') ?: ''));
        if ($code !== '') {
            $widget = WidgetClient::query()->where('site_code', $code)->where('is_active', true)->first();

            return $widget && $this->isRequestDomainAuthorized($request, $widget) ? $widget : null;
        }

        $widgetId = trim((string) $request->header('X-Widget-ID', ''));
        $candidates = WidgetClient::query()
            ->where('is_active', true)
            ->when($widgetId !== '', fn ($q) => $q->where(function ($inner) use ($widgetId) {
                $inner->where('widget_id', $widgetId)->orWhere('site_code', $widgetId);
            }))
            ->get();

        foreach ($candidates as $candidate) {
            if ($this->isRequestDomainAuthorized($request, $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isRequestDomainAuthorized(Request $request, WidgetClient $widget): bool
    {
        $origin = $request->header('Origin');
        $referer = $request->header('Referer');

        $isLoopbackWithoutHeaders = $origin === null
            && $referer === null
            && $widget->allow_localhost
            && in_array($request->ip(), ['127.0.0.1', '::1'], true);

        return $isLoopbackWithoutHeaders || $widget->isOriginAllowed($origin, $referer);
    }

    private function extractVietnamesePhone(string $text): ?string
    {
        $compact = preg_replace('/[\s.\-()]+/', '', $text) ?? '';
        if (preg_match('/^(?:\+?84|0)(?:3|5|7|8|9)\d{8}$/', $compact)) {
            return $compact;
        }

        return null;
    }

    private function cache(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }
}
