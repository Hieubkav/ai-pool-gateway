<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WidgetClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WidgetAdminController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateWidget($request);

        $widget = WidgetClient::create([
            ...$data,
            'site_code' => WidgetClient::generateSiteCode(),
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'widgets')
            ->with('success', "Đã tạo key CDN cho [{$widget->name}]: {$widget->site_code}");
    }

    public function update(Request $request, WidgetClient $widget): RedirectResponse
    {
        $data = $this->validateWidget($request, $widget);
        $data['is_active'] = $request->boolean('is_active');

        $widget->update($data);

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'widgets')
            ->with('success', "Đã cập nhật cấu hình CDN [{$widget->name}].");
    }

    public function toggle(WidgetClient $widget): RedirectResponse
    {
        $widget->update(['is_active' => ! $widget->is_active]);

        $state = $widget->is_active ? 'bật' : 'tạm tắt';

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'widgets')
            ->with('success', "Đã {$state} key CDN [{$widget->name}].");
    }

    public function rotate(WidgetClient $widget): RedirectResponse
    {
        $widget->update(['site_code' => WidgetClient::generateSiteCode()]);

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'widgets')
            ->with('success', "Đã xoay mã nhúng mới cho [{$widget->name}]: {$widget->site_code}");
    }

    public function destroy(WidgetClient $widget): RedirectResponse
    {
        $name = $widget->name;
        $widget->delete();

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'widgets')
            ->with('success', "Đã xóa key CDN [{$name}].");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateWidget(Request $request, ?WidgetClient $existing = null): array
    {
        $positionInput = (string) $request->input('position', 'bottom-right');
        if ($positionInput === 'bottom_right') {
            $positionInput = 'bottom-right';
        } elseif ($positionInput === 'bottom_left') {
            $positionInput = 'bottom-left';
        }
        $request->merge(['position' => $positionInput]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'allowed_domains' => ['nullable', 'string', 'max:2000'],
            'bot_name' => ['nullable', 'string', 'max:80'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'placeholder_text' => ['nullable', 'string', 'max:150'],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'position' => ['nullable', 'string', 'in:bottom-right,bottom-left'],
            'system_prompt' => ['nullable', 'string', 'max:4000'],
            'reasoning_effort' => ['required', 'string', 'in:low,medium,high'],
            'daily_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $botName = trim((string) ($validated['bot_name'] ?? '')) ?: ($existing?->bot_name ?: 'Trợ lý AI');
        $welcomeMessage = trim((string) ($validated['welcome_message'] ?? '')) ?: ($existing?->welcome_message ?: 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?');
        $placeholder = trim((string) ($validated['placeholder_text'] ?? '')) ?: ($existing?->placeholder_text ?: 'Nhập câu hỏi của bạn...');
        $primaryColor = ($validated['primary_color'] ?? null) ?: ($existing?->primary_color ?: '#2563eb');
        $position = ($validated['position'] ?? null) ?: ($existing?->position ?: 'bottom-right');

        $baseChatbox = $existing?->resolvedChatboxConfig() ?? WidgetClient::defaultChatboxConfig();
        $baseChatbox['brandColor'] = $primaryColor;
        $baseChatbox['position'] = $position === 'bottom-left' ? 'bottom_left' : 'bottom_right';
        $baseChatbox['assistantName'] = $botName;
        $baseChatbox['welcomeMessage'] = $welcomeMessage;
        $baseChatbox['inputPlaceholder'] = $placeholder;

        return [
            'name' => $validated['name'],
            'widget_id' => $existing?->widget_id ?: (Str::slug($validated['name']) ?: null),
            'allowed_domains' => $validated['allowed_domains'] ?? null,
            'allow_localhost' => $request->boolean('allow_localhost'),
            'bot_name' => $botName,
            'welcome_message' => $welcomeMessage,
            'placeholder_text' => $placeholder,
            'primary_color' => $primaryColor,
            'position' => $position,
            'chatbox_config' => $baseChatbox,
            'system_prompt' => $validated['system_prompt'] ?? null,
            'reasoning_effort' => $validated['reasoning_effort'],
            'daily_limit' => (int) $validated['daily_limit'],
        ];
    }
}
