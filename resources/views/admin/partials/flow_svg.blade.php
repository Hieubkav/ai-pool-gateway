@php
    $p = $prefix ?? 'sim';
@endphp

<div class="sim-flow-canvas-wrap">
    <svg id="{{ $p }}-flow-svg" class="sim-flow-svg" viewBox="0 0 920 330" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sơ đồ luồng F0 đến F8">
        <defs>
            <marker id="{{ $p }}-arr-muted" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5.5" markerHeight="5.5" orient="auto-start-reverse">
                <path d="M 0 1.5 L 8.5 5 L 0 8.5 z" fill="var(--grey-400)" />
            </marker>
            <marker id="{{ $p }}-arr-ok" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1.5 L 8.5 5 L 0 8.5 z" fill="var(--ok-dot)" />
            </marker>
            <marker id="{{ $p }}-arr-primary" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1.5 L 8.5 5 L 0 8.5 z" fill="var(--primary-500)" />
            </marker>
            <marker id="{{ $p }}-arr-warn" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1.5 L 8.5 5 L 0 8.5 z" fill="var(--warn-dot)" />
            </marker>
            <marker id="{{ $p }}-arr-err" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1.5 L 8.5 5 L 0 8.5 z" fill="var(--err-accent)" />
            </marker>
        </defs>

        <!-- 3 Tier Bands -->
        <rect x="8" y="6" width="904" height="102" rx="9" fill="var(--canvas)" stroke="var(--grey-200)" stroke-dasharray="4 3" />
        <text x="18" y="21" font-size="10.5" font-weight="700" fill="var(--grey-500)">TẦNG 1 · TIẾP NHẬN, CHẶN 0MS, CACHE 0Đ &amp; SỬA LỖI GÕ</text>

        <rect x="8" y="114" width="904" height="96" rx="9" fill="var(--canvas)" stroke="var(--grey-200)" stroke-dasharray="4 3" />
        <text x="18" y="129" font-size="10.5" font-weight="700" fill="var(--grey-500)">TẦNG 2 · SO KHỚP NGỮ NGHĨA 1-CALL (RERANKER) &amp; NÉN KHO KIẾN THỨC (PHẢI → TRÁI)</text>

        <rect x="8" y="216" width="904" height="108" rx="9" fill="var(--canvas)" stroke="var(--grey-200)" stroke-dasharray="4 3" />
        <text x="18" y="231" font-size="10.5" font-weight="700" fill="var(--grey-500)">TẦNG 3 · ĐỊNH TUYẾN NÃO AI THEO SCOPE, HẬU KIỂM &amp; LƯU NGẦM</text>

        <!-- Edges -->
        <path id="{{ $p }}-e-f0-f1" class="sf-edge" d="M 134 54 L 168 54" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f1-exit" class="sf-edge" d="M 238 78 L 238 87" stroke="var(--grey-400)" stroke-width="1.6" />
        <path id="{{ $p }}-e-f1-f2" class="sf-edge" d="M 308 54 L 348 54" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f2-exit" class="sf-edge" d="M 424 78 L 424 87" stroke="var(--grey-400)" stroke-width="1.6" />
        <path id="{{ $p }}-e-f2-f3" class="sf-edge" d="M 500 54 L 548 54" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f3-f3b" class="sf-edge" d="M 684 54 L 722 54" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f3-f4" class="sf-edge" d="M 616 78 L 616 122 L 732 122 L 732 135" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f3b-f4" class="sf-edge" d="M 812 78 L 812 122 L 732 122 L 732 135" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f4-exit" class="sf-edge" d="M 732 185 L 732 192" stroke="var(--grey-400)" stroke-width="1.6" />
        <path id="{{ $p }}-e-f4-f5" class="sf-edge" d="M 640 160 L 504 160" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f5-f6" class="sf-edge" d="M 188 188 L 188 223 L 100 223 L 100 242" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f6-f6a" class="sf-edge" d="M 172 260 L 222 260" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f6-f6b" class="sf-edge" d="M 172 292 L 222 292" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f6a-f7" class="sf-edge" d="M 406 260 L 450 260 L 450 276 L 474 276" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f6b-f7" class="sf-edge" d="M 406 292 L 450 292 L 450 276 L 474 276" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />
        <path id="{{ $p }}-e-f7-out" class="sf-edge" d="M 648 276 L 686 276" stroke="var(--grey-400)" stroke-width="1.6" marker-end="url(#{{ $p }}-arr-muted)" />

        <!-- Edge Branch Labels -->
        <text x="328" y="48" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Sạch</text>
        <text x="524" y="48" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Trượt</text>
        <text x="703" y="48" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Có</text>
        <text x="572" y="153" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Trượt Q&amp;A / Cache</text>
        <text x="197" y="254" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Trong</text>
        <text x="197" y="305" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Ngoài</text>

        <!-- TIER 1 NODES -->
        <g id="{{ $p }}-n-F0" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F0')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F0');}">
            <polygon points="28,31 134,31 125,77 19,77" fill="var(--surface)" stroke="var(--ok-dot)" stroke-width="1.6" />
            <text x="76" y="49" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F0 · Input</text>
            <text id="{{ $p }}-m-F0" x="76" y="66" font-size="10" text-anchor="middle" fill="var(--grey-500)">Header FE · kb_hash</text>
        </g>

        <g id="{{ $p }}-n-F1" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F1')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F1');}">
            <polygon points="238,30 308,54 238,78 168,54" fill="var(--surface)" stroke="var(--warn-dot)" stroke-width="1.6" />
            <text x="238" y="51" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F1 · Bảo vệ</text>
            <text id="{{ $p }}-m-F1" x="238" y="65" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Hack · Dài · Spam</text>
        </g>
        <g id="{{ $p }}-n-F1_EXIT" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F1_EXIT')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F1_EXIT');}">
            <rect x="176" y="86" width="124" height="17" rx="8.5" fill="var(--err-bg)" stroke="var(--err-accent)" stroke-width="1.3" />
            <text id="{{ $p }}-m-F1_EXIT" x="238" y="98" font-size="9.5" font-weight="700" text-anchor="middle" fill="var(--err-fg)">Chặn ngay · 0 tok</text>
        </g>

        <g id="{{ $p }}-n-F2" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F2')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F2');}">
            <polygon points="424,30 500,54 424,78 348,54" fill="var(--surface)" stroke="var(--warn-dot)" stroke-width="1.6" />
            <text x="424" y="51" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F2 · Nhanh/Cache</text>
            <text id="{{ $p }}-m-F2" x="424" y="65" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Chào · Exact · Alias</text>
        </g>
        <g id="{{ $p }}-n-F2_EXIT" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F2_EXIT')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F2_EXIT');}">
            <rect x="360" y="86" width="128" height="17" rx="8.5" fill="var(--ok-bg)" stroke="var(--ok-dot)" stroke-width="1.3" />
            <text id="{{ $p }}-m-F2_EXIT" x="424" y="98" font-size="9.5" font-weight="700" text-anchor="middle" fill="var(--ok-fg)">Trả ngay · 0 tok</text>
        </g>

        <g id="{{ $p }}-n-F3" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F3')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F3');}">
            <polygon points="616,30 684,54 616,78 548,54" fill="var(--surface)" stroke="var(--warn-dot)" stroke-width="1.6" />
            <text x="616" y="51" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F3 · Lỗi gõ?</text>
            <text id="{{ $p }}-m-F3" x="616" y="65" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Không dấu / Telex</text>
        </g>

        <g id="{{ $p }}-n-F3B" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F3B')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F3B');}">
            <rect x="722" y="31" width="178" height="46" rx="8" fill="var(--surface)" stroke="var(--primary-500)" stroke-width="1.6" />
            <text x="811" y="50" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F3b · Model nhẹ 20B</text>
            <text id="{{ $p }}-m-F3B" x="811" y="67" font-size="10" text-anchor="middle" fill="var(--grey-500)">Sửa tiếng Việt chuẩn</text>
        </g>

        <!-- TIER 2 NODES (Right -> Left) -->
        <g id="{{ $p }}-n-F4" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F4')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F4');}">
            <polygon points="732,135 824,160 732,185 640,160" fill="var(--surface)" stroke="var(--warn-dot)" stroke-width="1.6" />
            <text x="732" y="156" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F4 · Reranker</text>
            <text id="{{ $p }}-m-F4" x="732" y="171" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Q&amp;A · Cache · Scope</text>
        </g>
        <g id="{{ $p }}-n-F4_EXIT" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F4_EXIT')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F4_EXIT');}">
            <rect x="650" y="189" width="164" height="17" rx="8.5" fill="var(--ok-bg)" stroke="var(--ok-dot)" stroke-width="1.3" />
            <text id="{{ $p }}-m-F4_EXIT" x="732" y="201" font-size="9.5" font-weight="700" text-anchor="middle" fill="var(--ok-fg)">Trúng Q&amp;A / Cache · 0 tok</text>
        </g>

        <g id="{{ $p }}-n-F5" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F5')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F5');}">
            <rect x="26" y="135" width="476" height="53" rx="8" fill="var(--surface)" stroke="var(--primary-500)" stroke-width="1.6" />
            <text x="264" y="156" font-size="12" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F5 · Nén ngữ cảnh AI (Trong Scope: Hybrid RAG + Top Q&amp;A · Ngoài Scope: Lite)</text>
            <text id="{{ $p }}-m-F5" x="264" y="175" font-size="10.5" text-anchor="middle" fill="var(--grey-500)">Lọc đúng đoạn tài liệu + Q&amp;A liên quan nhất + 6 tin gần nhất + Summary</text>
        </g>

        <!-- TIER 3 NODES -->
        <g id="{{ $p }}-n-F6" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F6')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F6');}">
            <polygon points="100,242 172,276 100,310 28,276" fill="var(--surface)" stroke="var(--warn-dot)" stroke-width="1.6" />
            <text x="100" y="272" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F6 · Scope?</text>
            <text id="{{ $p }}-m-F6" x="100" y="287" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Chọn não AI</text>
        </g>

        <g id="{{ $p }}-n-F6A" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F6A')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F6A');}">
            <rect x="222" y="241" width="184" height="34" rx="7" fill="var(--surface)" stroke="var(--primary-500)" stroke-width="1.6" />
            <text x="314" y="256" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F6a · AI Chính (120B)</text>
            <text id="{{ $p }}-m-F6A" x="314" y="269" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Luna medium · Tư vấn chuẩn</text>
        </g>

        <g id="{{ $p }}-n-F6B" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F6B')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F6B');}">
            <rect x="222" y="280" width="184" height="32" rx="7" fill="var(--surface)" stroke="var(--primary-500)" stroke-width="1.6" />
            <text x="314" y="294" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F6b · AI Nhẹ (20B Lite)</text>
            <text id="{{ $p }}-m-F6B" x="314" y="307" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Luna fast · Ngoài lề tiết kiệm</text>
        </g>

        <g id="{{ $p }}-n-F7" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'F7')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'F7');}">
            <rect x="474" y="251" width="174" height="50" rx="8" fill="var(--surface)" stroke="var(--primary-500)" stroke-width="1.6" />
            <text x="561" y="271" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">F7 · Hậu kiểm &amp; Xưng hô</text>
            <text id="{{ $p }}-m-F7" x="561" y="288" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Chống bịa giá · Bóc Tên/SĐT</text>
        </g>

        <g id="{{ $p }}-n-OUT" class="sf-node" tabindex="0" role="button" onclick="flowChartInspect('{{ $p }}', 'OUT')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();flowChartInspect('{{ $p }}', 'OUT');}">
            <polygon points="696,251 904,251 895,301 687,301" fill="var(--surface)" stroke="var(--ok-dot)" stroke-width="1.6" />
            <text x="795" y="271" font-size="11.5" font-weight="700" text-anchor="middle" fill="var(--grey-900)">Trả khách + F8 Lưu ngầm</text>
            <text id="{{ $p }}-m-OUT" x="795" y="288" font-size="9.5" text-anchor="middle" fill="var(--grey-500)">Lưu Cache 0đ · Dọn DB 6h</text>
        </g>
    </svg>
</div>

<div class="sim-flow-caption">
    <div class="sim-flow-cap-main">
        <span id="{{ $p }}-cap-label" class="sim-flow-cap-label">Sẵn sàng:</span>
        <span id="{{ $p }}-cap-text" class="sim-flow-cap-text">Bấm vào bất kỳ ô nào trên sơ đồ để xem cách xử lý &amp; số token thực tế.</span>
    </div>
    <div class="sim-flow-cap-right num">
        <span id="{{ $p }}-cap-cost"></span>
    </div>
</div>

<details id="{{ $p }}-dev-details" class="sim-flow-dev" hidden>
    <summary>Xem chi tiết kỹ thuật (Dev · F0–F8)</summary>
    <div id="{{ $p }}-dev-table" class="sim-flow-dev-table mono"></div>
</details>
