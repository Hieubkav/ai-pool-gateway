@php
    $cs = $constantsSnapshot ?? [];
    $counts = $cs['counts'] ?? [];
    $leadRules = $cs['lead_rules'] ?? [];
    $memoryRules = $cs['memory_rules'] ?? [];
    $synonymRows = $cs['synonym_rows'] ?? [];
    $f7aRules = $cs['f7a_rules'] ?? [];
    $f7bRules = $cs['f7b_rules'] ?? [];
    $cacheExclusions = $cs['cache_exclusion_rules'] ?? [];
    $rawLead = $cs['raw_lead_constants'] ?? [];
@endphp

<div class="rules-shell">
    {{-- Top Bar + 6 Single-Table Sub-Tabs (mỗi dòng = 1 hằng số SSOT từ code) --}}
    <div class="rules-topbar">
        <div class="seg-group rules-subtabs" role="tablist" aria-label="Nhóm hằng số và bộ lọc">
            <button type="button" class="seg-btn" role="tab" data-const-sub="lead" aria-pressed="true" aria-selected="true" onclick="switchConstantsSubTab('lead')">
                1. SĐT &amp; Họ tên ({{ count($leadRules) }})
            </button>
            <button type="button" class="seg-btn" role="tab" data-const-sub="memory" aria-pressed="false" aria-selected="false" onclick="switchConstantsSubTab('memory')">
                2. Trí nhớ 7 ô ({{ count($memoryRules) }})
            </button>
            <button type="button" class="seg-btn" role="tab" data-const-sub="synonyms" aria-pressed="false" aria-selected="false" onclick="switchConstantsSubTab('synonyms')">
                3. Đồng nghĩa ({{ count($synonymRows) }})
            </button>
            <button type="button" class="seg-btn" role="tab" data-const-sub="f7a" aria-pressed="false" aria-selected="false" onclick="switchConstantsSubTab('f7a')">
                4. Hậu kiểm F7a ({{ count($f7aRules) }})
            </button>
            <button type="button" class="seg-btn" role="tab" data-const-sub="f7b" aria-pressed="false" aria-selected="false" onclick="switchConstantsSubTab('f7b')">
                5. Làm sạch F7b ({{ count($f7bRules) }})
            </button>
            <button type="button" class="seg-btn" role="tab" data-const-sub="cache_excl" aria-pressed="false" aria-selected="false" onclick="switchConstantsSubTab('cache_excl')">
                6. Cấm lưu Cache ({{ count($cacheExclusions) }})
            </button>
        </div>

        <span class="pill pill-neutral num">Đọc trực tiếp từ code · SSOT</span>
    </div>

    {{-- ================= TAB 1: SĐT & HỌ TÊN ================= --}}
    <div class="rules-subpanel" data-const-panel="lead">
        <section class="card">
            <div class="card-head" style="padding:12px 18px;">
                <h2>1. Hằng số lọc SĐT &amp; Họ tên khách</h2>
                <span class="pill pill-ok">0ms · Đa ngành</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:240px;">Hằng số</th>
                            <th style="width:155px;">Quy mô</th>
                            <th>Mô tả</th>
                            <th class="th-num" style="width:82px;">Trạng thái</th>
                            <th class="th-num" style="width:104px;">Ví dụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leadRules as $idx => $rule)
                            @php $hasDemo = ! empty($rule['demo']); @endphp
                            <tr @if ($hasDemo) class="is-row-clickable" onclick="openRuleDemoModal(@js($rule['demo']))" @endif>
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="mono rules-cell-sub">{{ $rule['key'] }}</div>
                                </td>
                                <td class="rules-cell-metric num">{{ $rule['value'] }}</td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num">
                                    <span class="rules-status-txt {{ ! empty($rule['enabled']) ? 'is-on' : 'is-off' }}">
                                        ● {{ ! empty($rule['enabled']) ? 'Bật' : 'Tắt' }}
                                    </span>
                                </td>
                                <td class="td-num">
                                    @if ($hasDemo)
                                        <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openRuleDemoModal(@js($rule['demo']))">Xem chat</button>
                                    @else
                                        <span class="rules-cell-sub">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <details class="rules-dev-drawer">
                <summary>Xem chi tiết toàn bộ danh sách hằng số gốc trong LeadAndSummaryExtractor</summary>
                <div class="rules-dev-regex-wrap">
                    @if (! empty($rawLead['legacy_mobile_prefix_map']))
                        <div class="rules-dev-regex-group">
                            <strong>LEGACY_MOBILE_PREFIX_MAP ({{ count($rawLead['legacy_mobile_prefix_map']) }} đầu số 11 → 10)</strong>
                            <code class="rules-regex-code mono">{{ collect($rawLead['legacy_mobile_prefix_map'])->map(fn ($new, $old) => $old.'→'.$new)->implode(' · ') }}</code>
                        </div>
                    @endif
                    @if (! empty($rawLead['fake_test_phones']))
                        <div class="rules-dev-regex-group">
                            <strong>FAKE_TEST_PHONES ({{ count($rawLead['fake_test_phones']) }} số ảo)</strong>
                            <code class="rules-regex-code mono">{{ implode(' · ', $rawLead['fake_test_phones']) }}</code>
                        </div>
                    @endif
                    @if (! empty($rawLead['invalid_name_keywords']))
                        <div class="rules-dev-regex-group">
                            <strong>INVALID_NAME_KEYWORDS ({{ count($rawLead['invalid_name_keywords']) }} từ ASCII)</strong>
                            <code class="rules-regex-code mono">{{ implode(', ', $rawLead['invalid_name_keywords']) }}</code>
                        </div>
                    @endif
                    @if (! empty($rawLead['exact_diacritic_invalid_phrases']))
                        <div class="rules-dev-regex-group">
                            <strong>EXACT_DIACRITIC_INVALID_PHRASES ({{ count($rawLead['exact_diacritic_invalid_phrases']) }} cụm có dấu)</strong>
                            <code class="rules-regex-code mono">{{ implode(', ', $rawLead['exact_diacritic_invalid_phrases']) }}</code>
                        </div>
                    @endif
                    @if (! empty($rawLead['standalone_exact_invalid_words']))
                        <div class="rules-dev-regex-group">
                            <strong>STANDALONE_EXACT_INVALID_WORDS ({{ count($rawLead['standalone_exact_invalid_words']) }} từ đơn)</strong>
                            <code class="rules-regex-code mono">{{ implode(', ', $rawLead['standalone_exact_invalid_words']) }}</code>
                        </div>
                    @endif
                    @if (! empty($rawLead['exact_diacritic_invalid_words']))
                        <div class="rules-dev-regex-group">
                            <strong>EXACT_DIACRITIC_INVALID_WORDS ({{ count($rawLead['exact_diacritic_invalid_words']) }} từ cấm trong cụm)</strong>
                            <code class="rules-regex-code mono">{{ implode(', ', $rawLead['exact_diacritic_invalid_words']) }}</code>
                        </div>
                    @endif
                </div>
            </details>
        </section>
    </div>

    {{-- ================= TAB 2: TRÍ NHỚ 7 Ô ================= --}}
    <div class="rules-subpanel" data-const-panel="memory" hidden>
        <section class="card">
            <div class="card-head" style="padding:12px 18px;">
                <h2>2. Khóa trí nhớ 7 thông số khách hàng</h2>
                <span class="pill pill-cf">CustomerSpecState · 50+ lượt</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:240px;">Hằng số / Ô nhớ</th>
                            <th style="width:155px;">Quy tắc</th>
                            <th>Mô tả</th>
                            <th class="th-num" style="width:82px;">Trạng thái</th>
                            <th class="th-num" style="width:104px;">Ví dụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($memoryRules as $idx => $rule)
                            @php $hasDemo = ! empty($rule['demo']); @endphp
                            <tr @if ($hasDemo) class="is-row-clickable" onclick="openRuleDemoModal(@js($rule['demo']))" @endif>
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="mono rules-cell-sub">{{ $rule['key'] }}</div>
                                </td>
                                <td class="rules-cell-metric num">{{ $rule['value'] }}</td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num">
                                    <span class="rules-status-txt {{ ! empty($rule['enabled']) ? 'is-on' : 'is-off' }}">
                                        ● {{ ! empty($rule['enabled']) ? 'Bật' : 'Tắt' }}
                                    </span>
                                </td>
                                <td class="td-num">
                                    @if ($hasDemo)
                                        <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openRuleDemoModal(@js($rule['demo']))">Xem chat</button>
                                    @else
                                        <span class="rules-cell-sub">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ================= TAB 3: TỪ ĐIỂN ĐỒNG NGHĨA ================= --}}
    <div class="rules-subpanel" data-const-panel="synonyms" hidden>
        <section class="card">
            <div class="card-head" style="padding:11px 18px;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <h2>3. Từ điển đồng nghĩa Việt–Anh</h2>
                    <span class="log-count-pill num" id="const-syn-count">{{ count($synonymRows) }} nhóm · {{ number_format((int) ($counts['synonym_terms'] ?? 0), 0, ',', '.') }} cụm</span>
                </div>
                <input
                    type="text"
                    id="const-syn-search"
                    class="log-ctrl"
                    style="width:240px;"
                    placeholder="Tìm nhanh (vd: hosting, giá, ship...)"
                    oninput="filterSynonymTable(this.value)"
                >
            </div>
            <div class="table-wrap" style="max-height:540px;overflow-y:auto;">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:170px;">Từ gốc</th>
                            <th>Cụm từ đồng nghĩa cùng nhóm</th>
                            <th class="th-num" style="width:76px;">Số từ</th>
                        </tr>
                    </thead>
                    <tbody id="const-syn-tbody">
                        @foreach ($synonymRows as $idx => $row)
                            <tr data-syn-row="{{ strtolower(implode(' ', $row['terms'])) }}">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-cell-name">{{ $row['head'] }}</td>
                                <td class="rules-cell-desc mono" style="font-size:12px;">{{ implode(' · ', $row['terms']) }}</td>
                                <td class="td-num num" style="font-weight:600;color:var(--grey-700);">{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ================= TAB 4: HẬU KIỂM F7A ================= --}}
    <div class="rules-subpanel" data-const-panel="f7a" hidden>
        <section class="card">
            <div class="card-head" style="padding:12px 18px;">
                <h2>4. 11 chốt hậu kiểm chất lượng &amp; chống bịa (F7a)</h2>
                <span class="pill pill-warn">Tự sửa tối đa 1 lần · SLA 24s</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:115px;">Nhóm</th>
                            <th style="width:230px;">Mã lỗi / Quy tắc</th>
                            <th>Mô tả</th>
                            <th class="th-num" style="width:82px;">Trạng thái</th>
                            <th class="th-num" style="width:104px;">Ví dụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($f7aRules as $idx => $rule)
                            @php $hasDemo = ! empty($rule['demo']); @endphp
                            <tr @if ($hasDemo) class="is-row-clickable" onclick="openRuleDemoModal(@js($rule['demo']))" @endif>
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <span class="pill {{ $rule['group'] === 'Chống bịa' ? 'pill-err' : 'pill-cf' }}" style="font-size:11px;">
                                        {{ $rule['group'] }}
                                    </span>
                                </td>
                                <td>
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="mono rules-cell-sub">{{ $rule['key'] }}</div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num">
                                    <span class="rules-status-txt {{ ! empty($rule['enabled']) ? 'is-on' : 'is-off' }}">
                                        ● {{ ! empty($rule['enabled']) ? 'Bật' : 'Tắt' }}
                                    </span>
                                </td>
                                <td class="td-num">
                                    @if ($hasDemo)
                                        <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openRuleDemoModal(@js($rule['demo']))">Xem chat</button>
                                    @else
                                        <span class="rules-cell-sub">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ================= TAB 5: LÀM SẠCH F7B ================= --}}
    <div class="rules-subpanel" data-const-panel="f7b" hidden>
        <section class="card">
            <div class="card-head" style="padding:12px 18px;">
                <h2>5. 4 bộ làm sạch câu trả lời 0ms (F7b)</h2>
                <span class="pill pill-ok">Chạy tuần tự 1 → 4 · 0đ</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:240px;">Bộ xử lý (Class)</th>
                            <th style="width:155px;">Phạm vi</th>
                            <th>Mô tả</th>
                            <th class="th-num" style="width:82px;">Trạng thái</th>
                            <th class="th-num" style="width:104px;">Ví dụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($f7bRules as $idx => $rule)
                            @php $hasDemo = ! empty($rule['demo']); @endphp
                            <tr @if ($hasDemo) class="is-row-clickable" onclick="openRuleDemoModal(@js($rule['demo']))" @endif>
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="mono rules-cell-sub">{{ $rule['key'] }}</div>
                                </td>
                                <td class="rules-cell-metric num">{{ $rule['value'] }}</td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num">
                                    <span class="rules-status-txt {{ ! empty($rule['enabled']) ? 'is-on' : 'is-off' }}">
                                        ● {{ ! empty($rule['enabled']) ? 'Bật' : 'Tắt' }}
                                    </span>
                                </td>
                                <td class="td-num">
                                    @if ($hasDemo)
                                        <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openRuleDemoModal(@js($rule['demo']))">Xem chat</button>
                                    @else
                                        <span class="rules-cell-sub">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ================= TAB 6: CẤM LƯU CACHE ================= --}}
    <div class="rules-subpanel" data-const-panel="cache_excl" hidden>
        <section class="card">
            <div class="card-head" style="padding:12px 18px;">
                <h2>6. 6 quy tắc cấm lưu vào FAQ Cache</h2>
                <span class="pill pill-neutral">Chống trả sai ngữ cảnh</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:240px;">Hằng số / Luật chặn</th>
                            <th style="width:165px;">Điều kiện</th>
                            <th>Mô tả</th>
                            <th class="th-num" style="width:82px;">Trạng thái</th>
                            <th class="th-num" style="width:104px;">Ví dụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cacheExclusions as $idx => $rule)
                            @php $hasDemo = ! empty($rule['demo']); @endphp
                            <tr @if ($hasDemo) class="is-row-clickable" onclick="openRuleDemoModal(@js($rule['demo']))" @endif>
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="mono rules-cell-sub">{{ $rule['key'] }}</div>
                                </td>
                                <td class="rules-cell-metric num">{{ $rule['value'] }}</td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num">
                                    <span class="rules-status-txt {{ ! empty($rule['enabled']) ? 'is-on' : 'is-off' }}">
                                        ● {{ ! empty($rule['enabled']) ? 'Bật' : 'Tắt' }}
                                    </span>
                                </td>
                                <td class="td-num">
                                    @if ($hasDemo)
                                        <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openRuleDemoModal(@js($rule['demo']))">Xem chat</button>
                                    @else
                                        <span class="rules-cell-sub">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
