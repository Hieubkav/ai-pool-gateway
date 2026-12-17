        var simTraceRuns = [];
        var simActiveTraceIdx = -1;
        var flowChartState = {
            sim: { run: null, timers: [] },
            log: { run: null, timers: [] }
        };

        var FLOW_ALL_NODES = ['F0', 'F1', 'F1_EXIT', 'F2', 'F2_EXIT', 'F3', 'F3B', 'F4', 'F4_EXIT', 'F5', 'F6', 'F6A', 'F6B', 'F7', 'OUT'];
        var FLOW_EDGE_SLUGS = [
            'e-f0-f1', 'e-f1-exit', 'e-f1-f2', 'e-f2-exit', 'e-f2-f3',
            'e-f3-f3b', 'e-f3-f4', 'e-f3b-f4', 'e-f4-exit', 'e-f4-f5',
            'e-f5-f6', 'e-f6-f6a', 'e-f6-f6b', 'e-f6a-f7', 'e-f6b-f7', 'e-f7-out'
        ];
        var FLOW_DEFAULT_METRICS = {
            F0: 'Header FE · kb_hash',
            F1: 'Hack · Dài · Spam',
            F1_EXIT: 'Chặn ngay · 0 tok',
            F2: 'Chào · Exact · Alias',
            F2_EXIT: 'Trả ngay · 0 tok',
            F3: 'Không dấu / Telex',
            F3B: 'Sửa tiếng Việt chuẩn',
            F4: 'Q&A · Cache · Scope',
            F4_EXIT: 'Trúng Q&A / Cache · 0 tok',
            F5: 'Lọc đúng đoạn tài liệu + Q&A liên quan nhất + 6 tin gần nhất + Summary',
            F6: 'Chọn não AI',
            F6A: 'Luna medium · Tư vấn chuẩn',
            F6B: 'Luna fast · Ngoài lề tiết kiệm',
            F7: 'Chống bịa giá · Bóc Tên/SĐT',
            OUT: 'Lưu Cache 0đ · Dọn DB 6h'
        };
        var FLOW_IDLE_GUIDE = {
            F0: { label: 'F0 · Tiếp nhận đầu vào', text: 'Đọc câu hỏi khách hàng, ngôn ngữ, xưng hô FE và băm vân tay cấu hình (kb_hash) mà chưa cần tải kho tài liệu nặng.', cost: '0 tok' },
            F1: { label: 'F1 · Cổng Bảo vệ 0ms', text: 'Chặn ngay câu tấn công Prompt Injection (kể cả không dấu), tin nhắn quá dài (>1.500 ký tự), spam và tin chỉ có ảnh mà không tốn đồng AI nào.', cost: '0ms · 0 tok' },
            F2: { label: 'F2 · Trả lời nhanh & Cache 0đ', text: 'Khớp lời chào, cập nhật SĐT hoặc câu đã hỏi trùng trong Cache 7 ngày / Alias 24h → trả khách ngay trong ~15ms, tốn 0 token.', cost: '~15ms · 0 tok' },
            F3: { label: 'F3 · Phát hiện & Sửa lỗi gõ', text: 'Chỉ gọi Model nhẹ 20B sửa tiếng Việt khi khách gõ không dấu, dính Telex hoặc teencode; câu đã gõ chuẩn đi thẳng 0ms.', cost: '0ms hoặc ~135 tok' },
            F4: { label: 'F4 · Reranker so khớp 1-Call', text: 'Chấm điểm đồng thời Q&A mẫu, Cache ngữ nghĩa và mức liên quan kho tài liệu trong duy nhất 1 lượt gọi Reranker (0 LLM token).', cost: '0 LLM tok' },
            F5: { label: 'F5 · Nén ngữ cảnh AI', text: 'Nếu trong phạm vi shop: nén kho tài liệu gốc xuống còn 3 đoạn sát nhất + Top Q&A (giảm ~80% token). Nếu ngoài lề: dùng chế độ Lite bỏ toàn bộ tài liệu nặng.', cost: 'Tiết kiệm 80-92%' },
            F6: { label: 'F6 · Định tuyến não AI theo Scope', text: 'Câu hỏi trong phạm vi dịch vụ giao cho AI Chính (120B) để tư vấn chính xác; câu ngoài lề giao cho AI Nhẹ (20B Lite) để tiết kiệm quota.', cost: '120B hoặc 20B' },
            F7: { label: 'F7 · Hậu kiểm & Chuẩn hóa xưng hô', text: 'Kiểm tra chống bịa giá/link/ảnh (tự sửa tối đa 1 vòng nếu phát hiện lỗi), chuẩn hóa xưng hô FE và bóc tách Tên/SĐT khách hàng.', cost: '0ms kiểm tra' },
            F8: { label: 'Trả khách + F8 Lưu ngầm defer()', text: 'Trả kết quả ngay cho khách rồi mới ghi log, lưu Cache 0đ và tự dọn dữ liệu cũ mỗi 6 giờ mà không cần Worker hay Cron.', cost: 'Chạy ngầm 0ms' }
        };

        function flowChartClearTimers(prefix) {
            var st = flowChartState[prefix];
            if (!st) return;
            while (st.timers.length) {
                clearTimeout(st.timers.pop());
            }
        }

        function flowChartApplyEdges(prefix, edgeMap, animatedEdgeSlug) {
            FLOW_EDGE_SLUGS.forEach(function (slug) {
                var el = document.getElementById(prefix + '-' + slug);
                if (!el) return;
                el.classList.remove('sf-edge-anim');
                var kind = edgeMap ? edgeMap[slug] : null;
                if (edgeMap === null) {
                    el.classList.remove('sf-dim');
                    el.setAttribute('stroke', 'var(--grey-400)');
                    el.setAttribute('stroke-width', '1.6');
                    if (el.hasAttribute('marker-end')) el.setAttribute('marker-end', 'url(#' + prefix + '-arr-muted)');
                    return;
                }
                if (!kind) {
                    el.classList.add('sf-dim');
                    el.setAttribute('stroke', 'var(--grey-400)');
                    el.setAttribute('stroke-width', '1.4');
                    if (el.hasAttribute('marker-end')) el.setAttribute('marker-end', 'url(#' + prefix + '-arr-muted)');
                } else {
                    el.classList.remove('sf-dim');
                    var color = kind === 'ok' ? 'var(--ok-dot)'
                        : (kind === 'err' ? 'var(--err-accent)'
                        : (kind === 'warn' ? 'var(--warn-dot)' : 'var(--primary-500)'));
                    var marker = kind === 'ok' ? ('url(#' + prefix + '-arr-ok)')
                        : (kind === 'err' ? ('url(#' + prefix + '-arr-err)')
                        : (kind === 'warn' ? ('url(#' + prefix + '-arr-warn)') : ('url(#' + prefix + '-arr-primary)')));
                    el.setAttribute('stroke', color);
                    el.setAttribute('stroke-width', '2.4');
                    if (el.hasAttribute('marker-end')) el.setAttribute('marker-end', marker);
                    if (animatedEdgeSlug && animatedEdgeSlug === slug) {
                        el.classList.add('sf-edge-anim');
                    }
                }
            });
        }

        function flowChartFormatMs(ms) {
            var n = Number(ms || 0);
            if (n >= 1000) return (n / 1000).toFixed(1) + 's';
            return Math.round(n) + 'ms';
        }

        function flowChartStepMap(trace) {
            var map = {};
            ((trace && Array.isArray(trace.steps)) ? trace.steps : []).forEach(function (s) {
                map[s.id] = s;
            });
            return map;
        }

        function flowChartBuildExecution(run) {
            var trace = run.trace || {};
            var map = flowChartStepMap(trace);
            var f0 = map.F0 || {};
            var f1 = map.F1 || {};
            var f2 = map.F2 || {};
            var f3 = map.F3 || {};
            var f4 = map.F4 || {};
            var f5 = map.F5 || {};
            var f6 = map.F6 || {};
            var f7 = map.F7 || {};
            var f8 = map.F8 || {};

            var activeNodes = ['F0', 'F1'];
            var edgePairs = [{ slug: 'e-f0-f1', to: 'F1', kind: f1.status === 'blocked' ? 'err' : 'ok' }];

            if (f1.status === 'blocked') {
                activeNodes.push('F1_EXIT');
                edgePairs.push({ slug: 'e-f1-exit', to: 'F1_EXIT', kind: 'err' });
            } else {
                activeNodes.push('F2');
                edgePairs.push({ slug: 'e-f1-f2', to: 'F2', kind: 'ok' });

                if (f2.status === 'hit') {
                    activeNodes.push('F2_EXIT');
                    edgePairs.push({ slug: 'e-f2-exit', to: 'F2_EXIT', kind: 'ok' });
                } else {
                    activeNodes.push('F3');
                    edgePairs.push({ slug: 'e-f2-f3', to: 'F3', kind: 'primary' });

                    var f3Ran20b = f3.status === 'executed' || f3.status === 'hit' || f3.status === 'blocked'
                        || Number(f3.tokens || 0) > 0
                        || Boolean(f3.details && f3.details.normalized);

                    if (f3Ran20b) {
                        activeNodes.push('F3B');
                        edgePairs.push({
                            slug: 'e-f3-f3b',
                            to: 'F3B',
                            kind: f3.status === 'blocked' ? 'err' : (f3.status === 'hit' ? 'ok' : 'primary')
                        });
                    }

                    if (f3.status !== 'blocked' && f3.status !== 'hit') {
                        activeNodes.push('F4');
                        edgePairs.push({
                            slug: f3Ran20b ? 'e-f3b-f4' : 'e-f3-f4',
                            to: 'F4',
                            kind: 'primary'
                        });

                        if (f4.status === 'hit') {
                            activeNodes.push('F4_EXIT');
                            edgePairs.push({ slug: 'e-f4-exit', to: 'F4_EXIT', kind: 'ok' });
                        } else {
                            activeNodes.push('F5', 'F6');
                            edgePairs.push({ slug: 'e-f4-f5', to: 'F5', kind: 'primary' });
                            edgePairs.push({ slug: 'e-f5-f6', to: 'F6', kind: 'primary' });

                            var isLite20b = Boolean(f6.details && f6.details.tier === 'system1');
                            if (isLite20b) {
                                activeNodes.push('F6B');
                                edgePairs.push({ slug: 'e-f6-f6b', to: 'F6B', kind: 'primary' });
                                edgePairs.push({ slug: 'e-f6b-f7', to: 'F7', kind: f7.status === 'repaired' ? 'warn' : 'primary' });
                            } else {
                                activeNodes.push('F6A');
                                edgePairs.push({ slug: 'e-f6-f6a', to: 'F6A', kind: 'primary' });
                                edgePairs.push({ slug: 'e-f6a-f7', to: 'F7', kind: f7.status === 'repaired' ? 'warn' : 'primary' });
                            }
                            activeNodes.push('F7', 'OUT');
                            edgePairs.push({ slug: 'e-f7-out', to: 'OUT', kind: f7.status === 'repaired' ? 'warn' : 'ok' });
                        }
                    }
                }
            }

            var activeEdges = {};
            edgePairs.forEach(function (p) { activeEdges[p.slug] = p.kind; });

            var totalTok = Number(trace.total_tokens || 0);
            var totalMs = Number(run.duration_ms || trace.total_ms || 0);
            var keyName = String(trace.key_name || '');
            var isLite = Boolean(f6.details && f6.details.tier === 'system1');
            var reachedF3 = activeNodes.indexOf('F3') >= 0;

            var f1Shield = String((f1.details && (f1.details.shield || f1.details.reason)) || keyName || '');
            var f1ExitLabel = f1Shield.indexOf('injection') >= 0 ? 'Chặn Hack · 0 tok'
                : (f1Shield.indexOf('too_long') >= 0 ? 'Chặn Quá dài · 0 tok'
                : ((f1Shield.indexOf('rate_limit') >= 0 || f1Shield.indexOf('abuse') >= 0) ? 'Chặn Spam · 0 tok'
                : (f1Shield.indexOf('media') >= 0 ? 'Chỉ ảnh · 0 tok' : 'Chặn ngay · 0 tok')));

            var f4Metric = 'Bỏ qua';
            if (f4.status === 'hit') {
                f4Metric = 'Trúng · ' + flowChartFormatMs(f4.duration_ms);
            } else if (f4.status === 'executed') {
                var sc = (f4.details && typeof f4.details.max_scope_score === 'number') ? f4.details.max_scope_score : null;
                f4Metric = (sc !== null ? ('Scope ' + sc.toFixed(3)) : 'Đã chấm') + ' · ' + flowChartFormatMs(f4.duration_ms);
            } else if (f4.status === 'passed') {
                f4Metric = 'Đi qua · ' + flowChartFormatMs(f4.duration_ms);
            }

            var f5Metric = 'Không cần nạp kho';
            if (f5.status && f5.status !== 'skipped') {
                var origTok = Number(trace.original_context_tokens || 0);
                var compTok = Number(trace.compressed_context_tokens || 0);
                var savedPct = Number(trace.saved_percent || 0);
                if (origTok > 0 && savedPct > 0) {
                    f5Metric = (isLite ? 'Chế độ Lite: ' : 'Nén ')
                        + origTok.toLocaleString('en-US') + ' → ' + compTok.toLocaleString('en-US')
                        + ' tok (-' + savedPct + '%)';
                } else {
                    f5Metric = String(f5.summary || 'Đã dựng ngữ cảnh AI').slice(0, 72);
                }
            }

            var metrics = {
                F0: flowChartFormatMs(f0.duration_ms) + ' · 0 tok',
                F1: f1.status === 'blocked' ? 'Phát hiện chặn' : ('Sạch · ' + flowChartFormatMs(f1.duration_ms)),
                F1_EXIT: f1ExitLabel,
                F2: f2.status === 'hit' ? ('Trúng · ' + flowChartFormatMs(f2.duration_ms)) : (f2.status === 'skipped' ? 'Đã dừng' : ('Trượt · ' + flowChartFormatMs(f2.duration_ms))),
                F2_EXIT: 'Trả ngay · 0 tok',
                F3: !reachedF3
                    ? 'Đã dừng'
                    : ((f3.status === 'executed' || f3.status === 'hit' || f3.status === 'blocked') ? 'Có lỗi gõ' : 'Đã chuẩn dấu'),
                F3B: Number(f3.tokens || 0) > 0
                    ? (Number(f3.tokens).toLocaleString('en-US') + ' tok · ' + flowChartFormatMs(f3.duration_ms))
                    : ((f3.status === 'executed' || f3.status === 'hit' || f3.status === 'blocked') ? flowChartFormatMs(f3.duration_ms) : 'Bỏ qua · 0ms'),
                F4: f4Metric,
                F4_EXIT: 'Trúng Q&A / Cache · 0 tok',
                F5: f5Metric,
                F6: f6.status === 'skipped' ? 'Không gọi' : (isLite ? 'Ngoài Scope' : 'Trong Scope'),
                F6A: (f6.status === 'executed' && !isLite)
                    ? (Number(f6.tokens || 0).toLocaleString('en-US') + ' tok · ' + flowChartFormatMs(f6.duration_ms))
                    : 'Không gọi',
                F6B: (f6.status === 'executed' && isLite)
                    ? (Number(f6.tokens || 0).toLocaleString('en-US') + ' tok · ' + flowChartFormatMs(f6.duration_ms))
                    : 'Không gọi',
                F7: f7.status === 'repaired'
                    ? ('Tự sửa 1 vòng · ' + flowChartFormatMs(f7.duration_ms))
                    : (f7.status === 'skipped' ? 'Không cần' : ('Sạch · ' + flowChartFormatMs(f7.duration_ms))),
                OUT: (f8.details && f8.details.cache_scheduled) ? 'Lưu Cache 0đ + Dọn 6h' : 'Ghi log ngầm (defer)'
            };

            var verdictText = 'Hoàn tất';
            var verdictClass = 'pill-cf';
            var f6ModelStr = String((f6.details && f6.details.model) || '').toLowerCase();
            var f6EffortStr = String((f6.details && f6.details.reasoning_effort) || '');
            var isLunaRun = String(keyName).toUpperCase().indexOf('LUNA') === 0 || f6ModelStr.indexOf('luna') >= 0;
            if (keyName.indexOf('shield:') === 0 || f1.status === 'blocked') {
                verdictText = 'Chặn ở F1 · 0 token';
                verdictClass = 'pill-err';
            } else if (f2.status === 'hit') {
                verdictText = 'Dừng sớm ở F2 · 0 token (Tiết kiệm 100%)';
                verdictClass = 'pill-ok';
            } else if (f4.status === 'hit') {
                verdictText = 'Trúng F4 Reranker · 0 LLM token';
                verdictClass = 'pill-ok';
            } else if (isLite) {
                verdictText = (isLunaRun ? ('Ngoài Scope → Luna (' + (f6EffortStr || 'none') + ')') : 'Ngoài Scope → AI Nhẹ 20B') + ' · ' + totalTok.toLocaleString('en-US') + ' tok';
                verdictClass = isLunaRun ? 'pill-luna' : 'pill-ok';
            } else {
                verdictText = (isLunaRun ? ('Trong Scope → Luna (' + (f6EffortStr || 'low') + ')') : 'Trong Scope → AI Chính 120B') + ' · ' + totalTok.toLocaleString('en-US') + ' tok';
                verdictClass = isLunaRun ? 'pill-luna' : 'pill-cf';
            }

            var topStatText = totalMs.toLocaleString('en-US') + ' ms · ' + totalTok.toLocaleString('en-US') + ' tok'
                + (Number(trace.saved_percent || 0) > 0 ? (' · Giảm ' + trace.saved_percent + '% kho') : (totalTok === 0 ? ' · Tiết kiệm 100% AI' : ''));

            return {
                map: map,
                activeNodes: activeNodes,
                edgePairs: edgePairs,
                activeEdges: activeEdges,
                metrics: metrics,
                verdictText: verdictText,
                verdictClass: verdictClass,
                topStatText: topStatText,
                totalTok: totalTok,
                totalMs: totalMs
            };
        }

        function flowChartNodeToStepId(nodeOrStepId) {
            if (nodeOrStepId === 'F1_EXIT') return 'F1';
            if (nodeOrStepId === 'F2_EXIT') return 'F2';
            if (nodeOrStepId === 'F3B') return 'F3';
            if (nodeOrStepId === 'F4_EXIT') return 'F4';
            if (nodeOrStepId === 'F6A' || nodeOrStepId === 'F6B') return 'F6';
            if (nodeOrStepId === 'OUT') return 'F8';
            return nodeOrStepId;
        }

        function flowChartFocusTargetNode(nodeOrStepId, exec) {
            if (FLOW_ALL_NODES.indexOf(nodeOrStepId) >= 0) {
                if (nodeOrStepId === 'F6' && exec) {
                    if (exec.activeNodes.indexOf('F6A') >= 0) return 'F6A';
                    if (exec.activeNodes.indexOf('F6B') >= 0) return 'F6B';
                }
                return nodeOrStepId;
            }
            if (nodeOrStepId === 'F8') return 'OUT';
            return nodeOrStepId;
        }

        function flowChartInspect(prefix, nodeOrStepId) {
            var capLabel = document.getElementById(prefix + '-cap-label');
            var capText = document.getElementById(prefix + '-cap-text');
            var capCost = document.getElementById(prefix + '-cap-cost');
            var stepId = flowChartNodeToStepId(nodeOrStepId);
            var st = flowChartState[prefix];

            if (!st || !st.run || !st.run._exec) {
                var guide = FLOW_IDLE_GUIDE[stepId] || FLOW_IDLE_GUIDE.F0;
                var idleNode = stepId === 'F8' ? 'OUT' : nodeOrStepId;
                FLOW_ALL_NODES.forEach(function (id) {
                    var g = document.getElementById(prefix + '-n-' + id);
                    if (g) g.classList.toggle('sf-focus', id === idleNode);
                });
                if (capLabel) capLabel.textContent = guide.label + ':';
                if (capText) capText.textContent = guide.text;
                if (capCost) capCost.textContent = guide.cost;
                return;
            }

            var exec = st.run._exec;
            var step = exec.map[stepId];
            var focusNodeId = flowChartFocusTargetNode(nodeOrStepId, exec);

            FLOW_ALL_NODES.forEach(function (id) {
                var g = document.getElementById(prefix + '-n-' + id);
                if (g) g.classList.toggle('sf-focus', id === focusNodeId);
            });

            if (!step) return;
            var labelPrefix = step.id + ' · ' + step.title;
            if (nodeOrStepId === 'F1_EXIT') labelPrefix = 'Dừng & Chặn ngay ở F1';
            else if (nodeOrStepId === 'F2_EXIT') labelPrefix = 'Trả lời ngay ở F2 (0 token)';
            else if (nodeOrStepId === 'F4_EXIT') labelPrefix = 'Trả lời ngay ở F4 (Reranker)';
            else if (nodeOrStepId === 'OUT') labelPrefix = 'Trả khách + F8 Lưu ngầm';

            if (capLabel) capLabel.textContent = labelPrefix + ':';
            if (capText) capText.textContent = step.summary || (FLOW_IDLE_GUIDE[stepId] ? FLOW_IDLE_GUIDE[stepId].text : '');

            if (capCost) {
                if (nodeOrStepId === 'OUT' || nodeOrStepId === 'F1_EXIT' || nodeOrStepId === 'F2_EXIT' || nodeOrStepId === 'F4_EXIT') {
                    capCost.textContent = 'Tổng: ' + exec.totalMs.toLocaleString('en-US') + ' ms · ' + exec.totalTok.toLocaleString('en-US') + ' tok';
                } else if (step.status === 'skipped') {
                    capCost.textContent = 'Không chạy · 0 tok';
                } else {
                    var parts = [Number(step.duration_ms || 0).toLocaleString('en-US') + ' ms', Number(step.tokens || 0).toLocaleString('en-US') + ' tok'];
                    if (Number(step.neurons || 0) > 0) parts.push(Number(step.neurons).toFixed(3) + ' neu');
                    capCost.textContent = parts.join(' · ');
                }
            }
        }

        function flowChartRenderDevTable(prefix, trace) {
            var devDetails = document.getElementById(prefix + '-dev-details');
            var table = document.getElementById(prefix + '-dev-table');
            if (!devDetails || !table) return;
            var steps = (trace && Array.isArray(trace.steps)) ? trace.steps : [];
            devDetails.hidden = steps.length === 0;
            devDetails.open = false;
            table.innerHTML = steps.map(function (s) {
                var detailPairs = [];
                if (s.details && typeof s.details === 'object') {
                    Object.keys(s.details).forEach(function (k) {
                        var v = s.details[k];
                        if (v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) return;
                        var vs = Array.isArray(v) ? v.join(', ') : (typeof v === 'boolean' ? (v ? 'true' : 'false') : String(v));
                        detailPairs.push(k + '=' + vs.slice(0, 60));
                    });
                }
                return '<div class="sim-flow-dev-row' + (s.status === 'skipped' ? ' is-skip' : '') + '">'
                    + '<strong>' + simEscHtml(s.id) + '</strong>'
                    + '<span>' + simEscHtml(s.status) + '</span>'
                    + '<span>' + simEscHtml(s.engine || '-') + '</span>'
                    + '<span>' + simEscHtml(s.summary || '') + (detailPairs.length ? ' [' + simEscHtml(detailPairs.join(' · ')) + ']' : '') + '</span>'
                    + '<span class="num" style="text-align:right;">' + Number(s.duration_ms || 0) + 'ms · ' + Number(s.tokens || 0).toLocaleString('en-US') + ' tok</span>'
                    + '</div>';
            }).join('');
        }

        function flowChartApplyRun(prefix, run) {
            flowChartClearTimers(prefix);
            var exec = flowChartBuildExecution(run);
            run._exec = exec;
            flowChartState[prefix].run = run;

            Object.keys(exec.metrics).forEach(function (k) {
                var m = document.getElementById(prefix + '-m-' + k);
                if (m) m.textContent = exec.metrics[k];
            });

            FLOW_ALL_NODES.forEach(function (id) {
                var g = document.getElementById(prefix + '-n-' + id);
                if (!g) return;
                g.classList.remove('sf-focus');
                g.classList.toggle('sf-dim', exec.activeNodes.indexOf(id) === -1);
            });

            flowChartApplyEdges(prefix, exec.activeEdges, null);
            flowChartRenderDevTable(prefix, run.trace);

            var lastNode = exec.activeNodes[exec.activeNodes.length - 1] || 'F0';
            flowChartInspect(prefix, lastNode);
            return exec;
        }

        function flowChartReplay(prefix) {
            var st = flowChartState[prefix];
            if (!st || !st.run) return;
            flowChartClearTimers(prefix);

            var exec = st.run._exec || flowChartBuildExecution(st.run);
            var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (prefersReduced) {
                flowChartApplyRun(prefix, st.run);
                return;
            }

            FLOW_ALL_NODES.forEach(function (id) {
                var g = document.getElementById(prefix + '-n-' + id);
                if (g) { g.classList.add('sf-dim'); g.classList.remove('sf-focus'); }
            });
            flowChartApplyEdges(prefix, {}, null);

            var reachedNodes = {};
            var partialEdges = {};

            exec.activeNodes.forEach(function (nodeId, idx) {
                var timer = setTimeout(function () {
                    reachedNodes[nodeId] = true;
                    Object.keys(reachedNodes).forEach(function (nid) {
                        var g = document.getElementById(prefix + '-n-' + nid);
                        if (g) g.classList.remove('sf-dim');
                    });

                    var incomingSlug = null;
                    exec.edgePairs.forEach(function (p) {
                        if (p.to === nodeId) {
                            partialEdges[p.slug] = p.kind;
                            incomingSlug = p.slug;
                        }
                    });
                    flowChartApplyEdges(prefix, partialEdges, incomingSlug);
                    flowChartInspect(prefix, nodeId);
                }, idx * 420 + 60);
                st.timers.push(timer);
            });

            var endTimer = setTimeout(function () {
                flowChartApplyEdges(prefix, exec.activeEdges, null);
            }, exec.activeNodes.length * 420 + 480);
            st.timers.push(endTimer);
        }

        function simFlowReset() {
            flowChartClearTimers('sim');
            simTraceRuns = [];
            simActiveTraceIdx = -1;
            flowChartState.sim.run = null;

            var loading = document.getElementById('sim-flow-loading');
            var turnBadge = document.getElementById('sim-flow-turn-badge');
            var verdictBadge = document.getElementById('sim-flow-verdict-badge');
            var topStat = document.getElementById('sim-flow-top-stat');
            var replayBtn = document.getElementById('sim-flow-replay-btn');
            var devDetails = document.getElementById('sim-dev-details');
            var subtitle = document.getElementById('sim-flow-subtitle');

            if (loading) loading.hidden = true;
            if (turnBadge) turnBadge.hidden = true;
            if (verdictBadge) verdictBadge.hidden = true;
            if (topStat) topStat.hidden = true;
            if (replayBtn) replayBtn.hidden = true;
            if (devDetails) { devDetails.hidden = true; devDetails.open = false; }
            if (subtitle) subtitle.textContent = 'Bấm chọn câu mẫu phía trên hoặc gõ tin nhắn — đường chạy thật sẽ sáng đèn kèm thời gian và token từng bước.';

            Object.keys(FLOW_DEFAULT_METRICS).forEach(function (k) {
                var m = document.getElementById('sim-m-' + k);
                if (m) m.textContent = FLOW_DEFAULT_METRICS[k];
            });
            FLOW_ALL_NODES.forEach(function (id) {
                var g = document.getElementById('sim-n-' + id);
                if (g) g.classList.remove('sf-dim', 'sf-focus');
            });
            flowChartApplyEdges('sim', null, null);

            var capLabel = document.getElementById('sim-cap-label');
            var capText = document.getElementById('sim-cap-text');
            var capCost = document.getElementById('sim-cap-cost');
            if (capLabel) capLabel.textContent = 'Sẵn sàng:';
            if (capText) capText.textContent = 'Gửi 1 tin nhắn trong khung chat phía trên hoặc bấm vào bất kỳ ô nào trên sơ đồ để xem cách xử lý & số token thực tế.';
            if (capCost) capCost.textContent = '';
        }

        function simFlowShowLoading(queryText) {
            flowChartClearTimers('sim');
            var loading = document.getElementById('sim-flow-loading');
            var loadingText = document.getElementById('sim-flow-loading-text');
            if (loading) loading.hidden = false;
            if (loadingText) {
                var q = String(queryText || '').trim();
                loadingText.textContent = 'Đang chạy "' + q.slice(0, 72) + (q.length > 72 ? '…' : '') + '" qua Pipeline F0 → F8…';
            }
        }

        function simFlowRenderRun(runIdx, scrollIntoView) {
            var run = simTraceRuns[runIdx];
            if (!run || !run.trace) return;
            simActiveTraceIdx = runIdx;

            var exec = flowChartApplyRun('sim', run);

            var loading = document.getElementById('sim-flow-loading');
            if (loading) loading.hidden = true;

            var turnBadge = document.getElementById('sim-flow-turn-badge');
            if (turnBadge) {
                var q = String(run.query || '');
                turnBadge.hidden = false;
                turnBadge.textContent = 'Lượt #' + run.turn + ' · "' + q.slice(0, 44) + (q.length > 44 ? '…' : '') + '"';
            }

            var verdictBadge = document.getElementById('sim-flow-verdict-badge');
            if (verdictBadge) {
                verdictBadge.hidden = false;
                verdictBadge.className = 'pill num ' + exec.verdictClass;
                verdictBadge.textContent = exec.verdictText;
            }

            var topStat = document.getElementById('sim-flow-top-stat');
            if (topStat) {
                topStat.hidden = false;
                topStat.textContent = exec.topStatText;
            }

            var replayBtn = document.getElementById('sim-flow-replay-btn');
            if (replayBtn) replayBtn.hidden = false;

            var subtitle = document.getElementById('sim-flow-subtitle');
            if (subtitle) {
                subtitle.textContent = 'Các ô sáng là đường hệ thống vừa đi qua; bấm vào bất kỳ ô nào để đọc giải thích chi tiết hoặc bấm "Chạy từng bước".';
            }

            if (scrollIntoView) {
                var card = document.getElementById('sim-flow-card');
                if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function simFlowReplay() {
            flowChartReplay('sim');
        }

        function reconstructTraceFromLegacyLog(log, queryText) {
            var key = String(log.cf_key || '');
            var model = String(log.model || '');
            var reason = String(log.reasoning_text || '');
            var totalTok = Number(log.total_tokens || 0);
            var totalMs = Number(log.duration_ms || 0);
            var neurons = Number(log.neurons || 0);

            var isShield = key.indexOf('shield:') === 0;
            var isF2Hit = key === 'cache:faq' || (key.indexOf('router:') === 0 && key !== 'router:qna_direct');
            var isF4Hit = key === 'router:qna_direct' || key === 'cache:faq_semantic';

            var normMatch = reason.match(/\[QueryNormalizer:\s*"([^"]+)"\s*→\s*"([^"]+)"\]/);
            var ragMatch = reason.match(/\[CloudRAG\s+([^\]]*?)\s+(\d+)→(\d+)\s+tok/i);
            var origTok = ragMatch ? Number(ragMatch[2]) : 0;
            var compTok = ragMatch ? Number(ragMatch[3]) : 0;
            var savedTok = origTok > compTok ? (origTok - compTok) : 0;
            var savedPct = origTok > 0 && savedTok > 0 ? Math.round((savedTok / origTok) * 100) : (totalTok === 0 ? 100 : 0);

            var isSys1 = /System-1|gpt-oss-20b/i.test(reason) || /20b/i.test(model);
            var hasRepair = /HallucinationGuard|OutputQualityGuard|LanguageGuard/i.test(reason);

            var exitStep = isShield ? 'F1' : (isF2Hit ? 'F2' : (isF4Hit ? 'F4' : 'F8'));
            var qPreview = String(queryText || '').slice(0, 64);

            var steps = [
                {
                    id: 'F0', tier: 'Tầng 1', title: 'Input & Lazy Header FE (kb_hash)', status: 'passed',
                    duration_ms: 0, tokens: 0, neurons: 0, engine: 'Lazy Tier 1',
                    summary: qPreview ? ('Nhận câu hỏi "' + qPreview + '" (dựng lại từ log cũ)') : 'Nhận yêu cầu từ ' + (log.source || 'API'),
                    details: { source: log.source || 'API' }
                },
                {
                    id: 'F1', tier: 'Tầng 1', title: 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)',
                    status: isShield ? 'blocked' : 'passed',
                    duration_ms: isShield ? totalMs : 0, tokens: 0, neurons: 0,
                    engine: isShield ? key : '0ms PHP',
                    summary: isShield ? ('Đã chặn tại F1 (' + key + ') · 0 token') : 'Sạch (đi qua cổng bảo vệ F1)',
                    details: isShield ? { shield: key } : {}
                },
                {
                    id: 'F2', tier: 'Tầng 1', title: 'Chào·SĐT & Exact/Alias Hash (trước 20B)',
                    status: isShield ? 'skipped' : (isF2Hit ? 'hit' : 'passed'),
                    duration_ms: isF2Hit ? totalMs : 0, tokens: 0, neurons: isF2Hit ? neurons : 0,
                    engine: isF2Hit ? key : 'FAQ 7d + Alias',
                    summary: isShield ? 'Không chạy (đã chặn ở F1)' : (isF2Hit ? ('Trúng nhanh ở F2 (' + key + ') · 0 token') : 'Trượt Fast-Path & Cache trực tiếp → đi tiếp F3'),
                    details: isF2Hit ? { route_key: key } : {}
                },
                {
                    id: 'F3', tier: 'Tầng 1', title: 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)',
                    status: (isShield || isF2Hit) ? 'skipped' : (normMatch ? 'executed' : 'skipped'),
                    duration_ms: 0, tokens: 0, neurons: 0,
                    engine: normMatch ? 'Model nhẹ 20B' : 'Gate 0ms',
                    summary: (isShield || isF2Hit) ? ('Không chạy (dừng sớm ở ' + exitStep + ')') : (normMatch ? ('Đã sửa: "' + normMatch[1] + '" → "' + normMatch[2] + '"') : 'Câu hỏi đã chuẩn dấu — bỏ qua 20B'),
                    details: normMatch ? { raw: normMatch[1], normalized: normMatch[2] } : {}
                },
                {
                    id: 'F4', tier: 'Tầng 2', title: '1-Call Batch Reranker (Q&A · Semantic Cache · File)',
                    status: (isShield || isF2Hit) ? 'skipped' : (isF4Hit ? 'hit' : 'passed'),
                    duration_ms: isF4Hit ? totalMs : 0, tokens: 0, neurons: isF4Hit ? neurons : 0,
                    engine: '@cf/baai/bge-reranker-base',
                    summary: (isShield || isF2Hit) ? ('Không chạy (dừng sớm ở ' + exitStep + ')') : (isF4Hit ? ('Trúng ' + key + ' qua Reranker · 0 LLM tok') : 'Chấm điểm Reranker xong → chuyển F5/F6'),
                    details: isF4Hit ? { route_key: key } : {}
                },
                {
                    id: 'F5', tier: 'Tầng 2', title: 'Xây ngữ cảnh AI theo Scope (RAG + Q&A + Summary)',
                    status: (isShield || isF2Hit || isF4Hit) ? 'skipped' : 'executed',
                    duration_ms: 0, tokens: 0, neurons: 0,
                    engine: ragMatch ? ('CloudRAG (' + ragMatch[1].trim() + ')') : (isSys1 ? 'Lite Context' : 'Context Builder'),
                    summary: (isShield || isF2Hit || isF4Hit)
                        ? ('Không chạy (dừng sớm ở ' + exitStep + ')')
                        : (origTok > 0 ? ('Nén ngữ cảnh ' + origTok.toLocaleString('en-US') + ' → ' + compTok.toLocaleString('en-US') + ' tok (-' + savedPct + '%)') : 'Đã nạp ngữ cảnh vào AI'),
                    details: origTok > 0 ? { original_tokens: origTok, compressed_tokens: compTok, saved_percent: savedPct } : {}
                },
                {
                    id: 'F6', tier: 'Tầng 3', title: 'Định tuyến & Gọi não AI theo Scope',
                    status: (isShield || isF2Hit || isF4Hit) ? 'skipped' : 'executed',
                    duration_ms: (isShield || isF2Hit || isF4Hit) ? 0 : totalMs,
                    tokens: (isShield || isF2Hit || isF4Hit) ? 0 : totalTok,
                    neurons: (isShield || isF2Hit || isF4Hit) ? 0 : neurons,
                    engine: key + ' · ' + model,
                    summary: (isShield || isF2Hit || isF4Hit)
                        ? ('Không gọi AI (dừng sớm ở ' + exitStep + ')')
                        : ((isSys1 ? 'Model nhẹ 20B' : 'Model chính 120B') + ' (' + key + ') · ' + totalTok.toLocaleString('en-US') + ' tok'),
                    details: (isShield || isF2Hit || isF4Hit) ? {} : { tier: isSys1 ? 'system1' : 'system2', key_name: key, model: model }
                },
                {
                    id: 'F7', tier: 'Tầng 3', title: 'Hậu kiểm gộp (F7a Audit + F7b 4 Post-Processors)',
                    status: (isShield || isF2Hit || isF4Hit) ? 'skipped' : (hasRepair ? 'repaired' : 'passed'),
                    duration_ms: 0, tokens: 0, neurons: 0,
                    engine: hasRepair ? 'Guard + Auto-Repair' : '0ms Deterministic',
                    summary: (isShield || isF2Hit || isF4Hit) ? ('Không chạy (dừng sớm ở ' + exitStep + ')') : (hasRepair ? 'Hậu kiểm phát hiện lỗi & đã tự sửa' : 'Sạch + 4 Post-Processors & Trí nhớ 7 ô'),
                    details: {}
                },
                {
                    id: 'F8', tier: 'Tầng 3', title: 'Chạy ngầm defer() sau HTTP 200 (0 Worker · 0 Cron)',
                    status: 'deferred', duration_ms: 0, tokens: 0, neurons: 0,
                    engine: 'Laravel defer()',
                    summary: 'Ghi nhật ký request #' + log.id + ' (log cũ chưa lưu pipeline_trace chi tiết)',
                    details: { legacy_reconstructed: true }
                }
            ];

            return {
                exit_step: exitStep,
                key_name: key,
                total_tokens: totalTok,
                total_neurons: neurons,
                total_ms: totalMs,
                saved_tokens: savedTok,
                saved_percent: savedPct,
                original_context_tokens: origTok,
                compressed_context_tokens: compTok,
                steps: steps
            };
        }

        function renderLogFlowTab(log, queryText) {
            var hasRealTrace = Boolean(log.pipeline_trace && Array.isArray(log.pipeline_trace.steps) && log.pipeline_trace.steps.length > 0);
            var trace = hasRealTrace ? log.pipeline_trace : reconstructTraceFromLegacyLog(log, queryText);
            var run = {
                turn: log.id,
                query: queryText || '',
                duration_ms: Number(log.duration_ms || trace.total_ms || 0),
                trace: trace
            };
            var exec = flowChartApplyRun('log', run);

            var srcBadge = document.getElementById('log-flow-source-badge');
            if (srcBadge) {
                srcBadge.className = 'pill ' + (hasRealTrace ? 'pill-ok' : 'pill-neutral');
                srcBadge.textContent = hasRealTrace ? 'Trace thật' : 'Dựng lại từ log cũ';
            }
            var verdictBadge = document.getElementById('log-flow-verdict-badge');
            if (verdictBadge) {
                verdictBadge.className = 'pill num ' + exec.verdictClass;
                verdictBadge.textContent = exec.verdictText;
            }
            var topStat = document.getElementById('log-flow-top-stat');
            if (topStat) {
                topStat.textContent = exec.topStatText;
            }
        }

