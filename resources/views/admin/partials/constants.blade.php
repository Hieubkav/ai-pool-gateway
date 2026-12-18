@php
    $cs = $constantsSnapshot ?? [];
    $counts = $cs['counts'] ?? [];
    $leadRules = $cs['lead_rules'] ?? [];
    $memoryRules = $cs['memory_rules'] ?? [];
    $synonymRows = $cs['synonym_rows'] ?? [];
    $f7aRules = $cs['f7a_rules'] ?? [];
    $f7bRules = $cs['f7b_rules'] ?? [];
    $cacheExclusions = $cs['cache_exclusion_rules'] ?? [];
@endphp

<div class="rules-shell">
    {{-- Top Bar: 6 Single-Table Sub-Tabs --}}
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
    </div>

    {{-- ================= TAB 1: SĐT & HỌ TÊN ================= --}}
    <div class="rules-subpanel" data-const-panel="lead">
        <section class="card">
            <div class="card-head" style="padding:12px 16px;">
                <h2>1. Hằng số lọc SĐT &amp; Họ tên khách</h2>
                <span class="pill pill-ok">SSOT · 0ms</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th class="rules-col-key">Hằng số &amp; Quy mô</th>
                            <th>Mô tả</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leadRules as $idx => $rule)
                            <tr class="is-row-clickable" onclick="openConstDetailModal(@js($rule))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-col-key">
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="rules-metric-pill num">{{ $rule['value'] }}</span>
                                        <span class="mono rules-cell-sub">{{ $rule['key'] }}</span>
                                        @if (empty($rule['enabled']))
                                            <span class="rules-status-txt is-off">● Tắt</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($rule))">Chi tiết</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ================= TAB 2: TRÍ NHỚ 7 Ô ================= --}}
    <div class="rules-subpanel" data-const-panel="memory" hidden>
        <section class="card">
            <div class="card-head" style="padding:12px 16px;">
                <h2>2. Khóa trí nhớ 7 thông số khách hàng</h2>
                <span class="pill pill-cf">CustomerSpecState · 50+ lượt</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th class="rules-col-key">Hằng số &amp; Quy tắc</th>
                            <th>Mô tả</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($memoryRules as $idx => $rule)
                            <tr class="is-row-clickable" onclick="openConstDetailModal(@js($rule))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-col-key">
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="rules-metric-pill num">{{ $rule['value'] }}</span>
                                        <span class="mono rules-cell-sub">{{ $rule['key'] }}</span>
                                    </div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($rule))">Chi tiết</button>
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
            <div class="card-head" style="padding:11px 16px;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <h2>3. Từ điển đồng nghĩa Việt–Anh</h2>
                    <span class="log-count-pill num" id="const-syn-count">{{ count($synonymRows) }} nhóm · {{ number_format((int) ($counts['synonym_terms'] ?? 0), 0, ',', '.') }} cụm</span>
                </div>
                <input
                    type="text"
                    id="const-syn-search"
                    class="log-ctrl"
                    style="width:220px;"
                    placeholder="Tìm nhanh (vd: hosting, giá...)"
                    oninput="filterSynonymTable(this.value)"
                >
            </div>
            <div class="table-wrap" style="max-height:540px;overflow-y:auto;">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th style="width:165px;">Từ gốc</th>
                            <th>Cụm từ đồng nghĩa cùng nhóm</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody id="const-syn-tbody">
                        @foreach ($synonymRows as $idx => $row)
                            @php
                                $synDetail = [
                                    'key' => 'SYNONYM_GROUP_#'.($idx + 1),
                                    'source' => 'Nlp/Data/vietnamese_synonym_groups.php',
                                    'title' => 'Nhóm đồng nghĩa: '.$row['head'],
                                    'value' => $row['count'].' cụm từ',
                                    'desc' => 'Khi khách gõ bất kỳ cụm nào trong nhóm này, PHP RAG & BGE-M3 tự mở rộng tìm kiếm sang toàn bộ các từ đồng nghĩa Việt–Anh tương đương.',
                                    'why' => 'Khách hàng thường gọi cùng 1 dịch vụ theo nhiều cách khác nhau (tiếng Việt, viết tắt, tiếng Anh). Nhóm đồng nghĩa giúp tìm đúng tài liệu dù câu hỏi không trùng nguyên văn tiêu đề, đồng thời ưu tiên khớp cụm dài trước để không loãng nghĩa.',
                                    'items_type' => 'chips',
                                    'items' => $row['terms'],
                                    'enabled' => true,
                                ];
                            @endphp
                            <tr class="is-row-clickable" data-syn-row="{{ strtolower(implode(' ', $row['terms'])) }}" onclick="openConstDetailModal(@js($synDetail))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="rules-cell-name">{{ $row['head'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="rules-metric-pill num">{{ $row['count'] }} từ</span>
                                    </div>
                                </td>
                                <td class="rules-cell-desc mono" style="font-size:12px;">{{ implode(' · ', $row['terms']) }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($synDetail))">Chi tiết</button>
                                </td>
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
            <div class="card-head" style="padding:12px 16px;">
                <h2>4. 11 chốt hậu kiểm chất lượng &amp; chống bịa (F7a)</h2>
                <span class="pill pill-warn">Tự sửa tối đa 1 lần · SLA 24s</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th class="rules-col-key">Mã lỗi &amp; Nhóm</th>
                            <th>Mô tả</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($f7aRules as $idx => $rule)
                            <tr class="is-row-clickable" onclick="openConstDetailModal(@js($rule))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-col-key">
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="pill {{ $rule['group'] === 'Chống bịa' ? 'pill-err' : 'pill-cf' }}" style="font-size:10.5px;padding:1px 6px;">{{ $rule['group'] }}</span>
                                        <span class="mono rules-cell-sub">{{ $rule['key'] }}</span>
                                    </div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($rule))">Chi tiết</button>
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
            <div class="card-head" style="padding:12px 16px;">
                <h2>5. 4 bộ làm sạch câu trả lời 0ms (F7b)</h2>
                <span class="pill pill-ok">Tuần tự 1 → 4 · 0đ</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th class="rules-col-key">Bộ xử lý (Class)</th>
                            <th>Mô tả</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($f7bRules as $idx => $rule)
                            <tr class="is-row-clickable" onclick="openConstDetailModal(@js($rule))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-col-key">
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="rules-metric-pill num">{{ $rule['value'] }}</span>
                                        <span class="mono rules-cell-sub">{{ $rule['key'] }}</span>
                                    </div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($rule))">Chi tiết</button>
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
            <div class="card-head" style="padding:12px 16px;">
                <h2>6. 6 quy tắc cấm lưu vào FAQ Cache</h2>
                <span class="pill pill-neutral">Chống trả sai ngữ cảnh</span>
            </div>
            <div class="table-wrap">
                <table class="rules-table">
                    <thead>
                        <tr>
                            <th class="rules-col-idx">#</th>
                            <th class="rules-col-key">Hằng số &amp; Điều kiện</th>
                            <th>Mô tả</th>
                            <th class="th-num rules-col-act">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cacheExclusions as $idx => $rule)
                            <tr class="is-row-clickable" onclick="openConstDetailModal(@js($rule))">
                                <td class="rules-col-idx num">{{ $idx + 1 }}</td>
                                <td class="rules-col-key">
                                    <div class="rules-cell-name">{{ $rule['title'] }}</div>
                                    <div class="rules-cell-meta-row">
                                        <span class="rules-metric-pill num">{{ $rule['value'] }}</span>
                                        <span class="mono rules-cell-sub">{{ $rule['key'] }}</span>
                                    </div>
                                </td>
                                <td class="rules-cell-desc">{{ $rule['desc'] }}</td>
                                <td class="td-num rules-col-act">
                                    <button type="button" class="log-read-btn" onclick="event.stopPropagation(); openConstDetailModal(@js($rule))">Chi tiết</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
