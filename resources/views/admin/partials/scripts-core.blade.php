        var modal = document.getElementById('widget-modal');
        var logModal = document.getElementById('log-detail-modal');
        var form = document.getElementById('widget-form');

        var TAB_META = {
            pool: {
                title: 'AI Key Pool',
                desc: 'Xoay vòng tự động Cloudflare Workers AI & Groq từ file .env, theo dõi hạn mức theo ngày (UTC).'
            },
            logs: {
                title: 'Nhật ký Request',
                desc: 'Tra cứu hội thoại hỏi → đáp, tokens, Neurons và tốc độ xử lý theo giờ Việt Nam (GMT+7).'
            },
            widgets: {
                title: 'CDN Chat Widgets',
                desc: 'Cấp mã nhúng script cho từng website, khóa theo domain và đặt giới hạn câu hỏi mỗi ngày.'
            },
            tokens: {
                title: 'Server API Tokens',
                desc: 'Tạo Bearer Token chuẩn OpenAI để kết nối Satek CRM hoặc backend nội bộ vào Gateway.'
            },
            simulator: {
                title: 'FE Config Simulator',
                desc: 'Giả lập đầy đủ cấu hình BotConfig của Satek-Client-FE và test trực tiếp trên Pipeline thực tế (không lộ FE).'
            },
            rules: {
                title: 'Quy chuẩn & Lưu trữ (F0 → F8)',
                desc: 'Minh bạch toàn bộ ngưỡng chống spam, danh sách Guardrail an ninh, định tuyến AI và bản đồ lưu trữ DB/Cache đọc trực tiếp từ code.'
            }
        };

        function switchTab(tab, updateUrl) {
            if (!TAB_META[tab]) tab = 'pool';
            document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
                btn.setAttribute('aria-selected', btn.getAttribute('data-tab-btn') === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-tab-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
            document.getElementById('page-title').textContent = TAB_META[tab].title;
            document.getElementById('page-desc').textContent = TAB_META[tab].desc;

            var kpiStrip = document.getElementById('global-kpi-strip');
            var primaryCta = document.getElementById('page-primary-cta');
            if (kpiStrip) {
                if (tab === 'simulator' || tab === 'rules') kpiStrip.setAttribute('hidden', '');
                else kpiStrip.removeAttribute('hidden');
            }
            if (primaryCta) {
                if (tab === 'simulator' || tab === 'rules') primaryCta.setAttribute('hidden', '');
                else primaryCta.removeAttribute('hidden');
            }

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.replaceState({}, '', url.toString());
            }
        }

        document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchTab(btn.getAttribute('data-tab-btn'), true);
            });
        });
        switchTab(@json($currentTab), false);

        function filterPoolProvider(provider) {
            document.querySelectorAll('[data-pool-filter]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', btn.getAttribute('data-pool-filter') === provider ? 'true' : 'false');
            });
            document.querySelectorAll('[data-pool-row]').forEach(function (row) {
                var match = provider === 'all' || row.getAttribute('data-pool-row') === provider;
                row.style.display = match ? '' : 'none';
            });
        }

        function copyText(text, btn) {
            navigator.clipboard.writeText(String(text).trim()).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Đã copy ✓';
                setTimeout(function () { btn.textContent = prev; }, 1400);
            });
        }

        function setBrandPreset(color) {
            document.getElementById('f-color').value = color;
            syncPreview();
        }

        function syncPreview() {
            var color = document.getElementById('f-color').value || '#2563eb';
            document.getElementById('pv-hdr').textContent = document.getElementById('f-bot-name').value || 'Trợ lý AI';
            document.getElementById('pv-hdr').style.background = color;
            document.getElementById('pv-welcome').textContent = document.getElementById('f-welcome').value || 'Xin chào!';
        }

        function openCreateModal() {
            document.getElementById('modal-title').textContent = 'Tạo Key CDN mới';
            document.getElementById('modal-desc').textContent = 'Cấp mã nhúng dán thẳng vào website, sử dụng pool Cloudflare + Groq của server này.';
            document.getElementById('modal-submit').textContent = 'Tạo Key CDN';
            form.action = @json(route('admin.widgets.store'));
            document.getElementById('form-method').value = 'POST';
            document.getElementById('active-row').style.display = 'none';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = '';
            document.getElementById('f-domains').value = '';
            document.getElementById('f-prompt').value = '';
            document.getElementById('f-effort').value = 'low';
            document.getElementById('f-limit').value = '500';
            document.getElementById('f-localhost').checked = true;
            document.getElementById('f-active').checked = true;
            document.getElementById('f-bot-name').value = 'Trợ lý AI';
            document.getElementById('f-color').value = '#2563eb';
            document.getElementById('f-welcome').value = 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function openEditModal(w) {
            document.getElementById('modal-title').textContent = 'Sửa cấu hình: ' + w.name;
            document.getElementById('modal-desc').textContent = 'Cập nhật domain được phép, prompt AI hoặc giới hạn câu hỏi trong ngày.';
            document.getElementById('modal-submit').textContent = 'Lưu thay đổi';
            form.action = @json(url('/admin/widgets')) + '/' + w.id;
            document.getElementById('form-method').value = 'PUT';
            document.getElementById('active-row').style.display = 'flex';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = w.name || '';
            document.getElementById('f-domains').value = w.allowed_domains || '';
            document.getElementById('f-prompt').value = w.system_prompt || '';
            document.getElementById('f-effort').value = w.reasoning_effort || 'low';
            document.getElementById('f-limit').value = w.daily_limit ?? 500;
            document.getElementById('f-localhost').checked = !!w.allow_localhost;
            document.getElementById('f-active').checked = !!w.is_active;
            document.getElementById('f-bot-name').value = w.bot_name || 'Trợ lý AI';
            document.getElementById('f-color').value = w.primary_color || '#2563eb';
            document.getElementById('f-welcome').value = w.welcome_message || 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = w.position === 'bottom-left' ? 'bottom-left' : 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function closeModal() { modal.close(); }

        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        logModal.addEventListener('click', function (e) { if (e.target === logModal) logModal.close(); });
        logModal.addEventListener('close', function () { flowChartClearTimers('log'); });

        function switchLogModalTab(tab) {
            document.querySelectorAll('[data-log-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-log-tab') === tab;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-log-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-log-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function parseSatekJsonString(raw) {
            if (typeof raw !== 'string') return null;
            var t = raw.trim();
            if (!t.startsWith('{')) return null;
            try {
                var obj = JSON.parse(t);
                if (!obj || typeof obj !== 'object' || !('reply' in obj)) return null;
                if (!('name' in obj) && !('phone' in obj) && !('summary' in obj)) return null;
                var norm = function (v) {
                    if (typeof v !== 'string') return null;
                    var s = v.trim();
                    return (!s || /^(null|none|n\/a)$/i.test(s)) ? null : s;
                };
                return {
                    reply: typeof obj.reply === 'string' ? obj.reply.trim() : String(obj.reply || ''),
                    name: norm(obj.name),
                    phone: norm(obj.phone),
                    summary: norm(obj.summary)
                };
            } catch (e) {
                return null;
            }
        }

        function extractSystemMemorySections(systemText) {
            if (!systemText) return '';
            var blocks = [];
            var knownMatch = systemText.match(/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (knownMatch && knownMatch[0]) blocks.push(knownMatch[0].trim());
            var sumMatch = systemText.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (sumMatch && sumMatch[0]) blocks.push(sumMatch[0].trim());
            return blocks.join('\n\n');
        }

        function splitReasoningDiagnostics(raw) {
            if (!raw || typeof raw !== 'string') return { tags: [], thought: '' };
            var tags = [];
            var thoughtLines = [];
            raw.split(/\r?\n/).forEach(function (line) {
                var trimmed = line.trim();
                if (!trimmed) return;
                if (trimmed.startsWith('[') && trimmed.endsWith(']')) {
                    tags.push(trimmed.slice(1, -1));
                } else {
                    thoughtLines.push(line);
                }
            });
            return { tags: tags, thought: thoughtLines.join('\n').trim() };
        }

        function renderDiagnosticPills(container, tags) {
            container.innerHTML = '';
            tags.forEach(function (tag) {
                var pill = document.createElement('span');
                var isGuard = /Guard|blocked|abstained|Shield/i.test(tag);
                var isFast = /FastRouter|FAQ cache/i.test(tag);
                pill.className = 'pill ' + (isGuard ? 'pill-warn' : (isFast ? 'pill-ok' : 'pill-cf'));
                pill.style.fontSize = '11px';
                pill.textContent = tag;
                container.appendChild(pill);
            });
        }

        function flattenMsgContent(content) {
            if (typeof content === 'string') return content;
            if (!Array.isArray(content)) return JSON.stringify(content, null, 2);
            return content.map(function (part) {
                if (typeof part === 'string') return part;
                if (part && typeof part.text === 'string') return part.text;
                if (part && part.type === 'image_url') return '[Hình ảnh đính kèm]';
                return JSON.stringify(part);
            }).join('\n');
        }

        function openLogModal(log) {
            document.getElementById('log-modal-title').textContent = 'Request #' + log.id + ' · ' + log.source;
            var metaParts = [
                log.time_vn ? ('VN: ' + log.time_vn) : null,
                'Key: ' + log.cf_key,
                'Status: ' + log.status_code,
                log.total_tokens ? ('Tokens: ' + log.total_tokens + ' (' + (log.prompt_tokens || 0) + ' in / ' + (log.completion_tokens || 0) + ' out)') : null,
                log.neurons !== null ? ('Neurons: ' + Number(log.neurons).toFixed(2)) : null,
                'Latency: ' + log.duration_ms + ' ms'
            ].filter(Boolean);
            document.getElementById('log-modal-meta').textContent = metaParts.join(' · ');

            var msgs = Array.isArray(log.messages) ? log.messages : [];
            var systemTexts = [];
            var convoMsgs = [];
            var lastUserText = '';

            msgs.forEach(function (m) {
                var role = (m && m.role) ? String(m.role).toLowerCase() : 'user';
                var txt = flattenMsgContent(m ? m.content : '');
                if (role === 'system' || role === 'developer') {
                    if (txt.trim()) systemTexts.push(txt.trim());
                } else {
                    convoMsgs.push({ role: role, text: txt });
                    if (role === 'user' && txt.trim()) lastUserText = txt.trim();
                }
            });

            var fullSystem = systemTexts.join('\n\n');
            var inputMemory = extractSystemMemorySections(fullSystem);

            var satek = log.satek || parseSatekJsonString(log.response_text || '');
            var schemaPill = document.getElementById('log-schema-pill');
            var satekWrap = document.getElementById('log-satek-wrap');
            var plainNotice = document.getElementById('log-plain-notice');

            if (satek) {
                schemaPill.className = 'pill pill-ok';
                schemaPill.textContent = 'JSON 4 trường';
                satekWrap.removeAttribute('hidden');
                plainNotice.setAttribute('hidden', '');

                document.getElementById('log-val-name').textContent = satek.name || '—';
                document.getElementById('log-val-phone').textContent = satek.phone || '—';
                var sumText = satek.summary || '— (Chưa có tóm tắt)';
                document.getElementById('log-val-summary').textContent = sumText;

                var copySumBtn = document.getElementById('log-copy-summary');
                copySumBtn.hidden = !satek.summary;
                copySumBtn.onclick = function () { copyText(satek.summary || '', copySumBtn); };

                var prevWrap = document.getElementById('log-prev-summary-wrap');
                var prevEl = document.getElementById('log-val-prev-summary');
                var sumStatusPill = document.getElementById('log-summary-status-pill');
                var prevSumMatch = fullSystem.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\s*\r?\n([\s\S]*?)(?=\n#\s|\n<[a-z_]+>|$)/i);
                var prevSum = prevSumMatch && prevSumMatch[1] ? prevSumMatch[1].trim() : '';
                var currSum = (satek.summary || '').trim();
                if (!prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-ok';
                    sumStatusPill.textContent = 'Mới tạo';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum && prevSum === currSum) {
                    sumStatusPill.className = 'pill pill-neutral';
                    sumStatusPill.textContent = 'Không đổi (không dup)';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-info';
                    sumStatusPill.textContent = 'Đã cập nhật';
                    sumStatusPill.removeAttribute('hidden');
                } else {
                    sumStatusPill.setAttribute('hidden', '');
                }
                if (prevSum && prevSum !== currSum) {
                    prevEl.textContent = prevSum;
                    prevWrap.open = false;
                    prevWrap.removeAttribute('hidden');
                } else {
                    prevWrap.open = false;
                    prevWrap.setAttribute('hidden', '');
                }
            } else {
                schemaPill.className = 'pill pill-neutral';
                schemaPill.textContent = 'Text thuần';
                satekWrap.setAttribute('hidden', '');
                plainNotice.removeAttribute('hidden');
            }

            var latestQWrap = document.getElementById('log-latest-q-wrap');
            if (lastUserText) {
                latestQWrap.removeAttribute('hidden');
                document.getElementById('log-latest-q').textContent = lastUserText;
            } else {
                latestQWrap.setAttribute('hidden', '');
            }

            var cleanReply = (satek && satek.reply) ? satek.reply : (log.response_text || '(Không có nội dung phản hồi)');
            document.getElementById('log-modal-reply').textContent = cleanReply;
            var copyReplyBtn = document.getElementById('log-copy-reply');
            copyReplyBtn.onclick = function () { copyText(cleanReply, copyReplyBtn); };

            // Tab 2: Messages (User/Assistant first, System Prompt collapsed)
            document.getElementById('log-tab-msg-count').textContent = String(msgs.length);

            var inputMemBox = document.getElementById('log-input-memory-box');
            if (inputMemory) {
                inputMemBox.removeAttribute('hidden');
                document.getElementById('log-input-memory-text').textContent = inputMemory;
            } else {
                inputMemBox.setAttribute('hidden', '');
            }

            var msgsContainer = document.getElementById('log-modal-messages');
            msgsContainer.innerHTML = '';
            if (convoMsgs.length > 0) {
                convoMsgs.forEach(function (item, index) {
                    var box = document.createElement('div');
                    box.className = 'msg-item' + (item.role === 'assistant' ? ' is-assistant' : '');

                    var roleEl = document.createElement('div');
                    roleEl.className = 'msg-item-role';
                    var leftRole = document.createElement('span');
                    leftRole.textContent = item.role + ' #' + (index + 1);
                    roleEl.appendChild(leftRole);
                    box.appendChild(roleEl);

                    var parsedTurn = item.role === 'assistant' ? parseSatekJsonString(item.text) : null;
                    var contentEl = document.createElement('div');
                    contentEl.textContent = (parsedTurn && parsedTurn.reply) ? parsedTurn.reply : item.text;
                    box.appendChild(contentEl);

                    if (parsedTurn && (parsedTurn.name || parsedTurn.phone || parsedTurn.summary)) {
                        var sub = document.createElement('div');
                        sub.className = 'msg-item-submeta';
                        var parts = [];
                        if (parsedTurn.name || parsedTurn.phone) {
                            parts.push('Lead: ' + [parsedTurn.name, parsedTurn.phone].filter(Boolean).join(' · '));
                        }
                        if (parsedTurn.summary) {
                            parts.push('Summary: ' + parsedTurn.summary);
                        }
                        sub.textContent = parts.join(' | ');
                        box.appendChild(sub);
                    }

                    msgsContainer.appendChild(box);
                });
            } else {
                var emptyBox = document.createElement('div');
                emptyBox.className = 'msg-item';
                emptyBox.textContent = msgs.length === 0 ? '(Log cũ trước khi bật lưu nội dung)' : '(Request chỉ chứa System Prompt)';
                msgsContainer.appendChild(emptyBox);
            }

            var sysDetails = document.getElementById('log-system-details');
            if (fullSystem) {
                sysDetails.removeAttribute('hidden');
                sysDetails.open = false;
                document.getElementById('log-system-summary-label').textContent = 'System Prompt đầy đủ (' + fullSystem.length.toLocaleString('en-US') + ' ký tự)';
                document.getElementById('log-modal-system').textContent = fullSystem;
                var copySysBtn = document.getElementById('log-copy-system');
                copySysBtn.onclick = function () { copyText(fullSystem, copySysBtn); };
            } else {
                sysDetails.setAttribute('hidden', '');
            }

            // Tab 3: Reasoning & Raw JSON + Gateway diagnostic pills on Tab 1 & Tab 3
            var parsedDiag = splitReasoningDiagnostics(log.reasoning_text || '');
            var diagSummaryWrap = document.getElementById('log-diag-summary-wrap');
            var diagTab3Wrap = document.getElementById('log-diag-tab3-wrap');
            if (parsedDiag.tags.length > 0) {
                renderDiagnosticPills(document.getElementById('log-diag-summary-pills'), parsedDiag.tags);
                renderDiagnosticPills(document.getElementById('log-diag-tab3-pills'), parsedDiag.tags);
                diagSummaryWrap.removeAttribute('hidden');
                diagTab3Wrap.removeAttribute('hidden');
            } else {
                diagSummaryWrap.setAttribute('hidden', '');
                diagTab3Wrap.setAttribute('hidden', '');
            }

            var errDot = document.getElementById('log-tab-err-dot');
            var eWrap = document.getElementById('log-error-wrap');
            if (log.error_message) {
                eWrap.removeAttribute('hidden');
                errDot.removeAttribute('hidden');
                document.getElementById('log-modal-error').textContent = log.error_message;
            } else {
                eWrap.setAttribute('hidden', '');
                errDot.setAttribute('hidden', '');
            }

            document.getElementById('log-modal-reasoning').textContent = parsedDiag.thought
                || (parsedDiag.tags.length > 0 ? '(Model không xuất CoT riêng — xem chẩn đoán Pipeline ở trên)' : '(Không có reasoning/chẩn đoán riêng ở lượt này)');

            var rawText = log.response_text || '(Trống)';
            var prettyRaw = rawText;
            if (typeof rawText === 'string' && rawText.trim().startsWith('{')) {
                try { prettyRaw = JSON.stringify(JSON.parse(rawText), null, 2); } catch (e) {}
            }
            document.getElementById('log-modal-raw').textContent = prettyRaw;
            var copyRawBtn = document.getElementById('log-copy-raw');
            copyRawBtn.onclick = function () { copyText(prettyRaw, copyRawBtn); };

            // Tab Sơ đồ F0 -> F8: dùng pipeline_trace thật nếu có, hoặc tự dựng lại sạch từ log cũ
            renderLogFlowTab(log, lastUserText);

            switchLogModalTab('summary');
            logModal.showModal();
        }

        function fmtVnd(n) {
            return Math.round(Number(n || 0)).toLocaleString('vi-VN') + 'đ';
        }

        function updatePoolQuotaWidgets(usage) {
            if (!usage || typeof usage !== 'object') return;
            var freePct = Number(usage.free_percent !== undefined ? usage.free_percent : (usage.percent || 0));
            var clampedFree = Math.max(0, Math.min(100, freePct));
            var freeBarClass = 'prog-fill' + (freePct >= 100 ? ' is-full' : (freePct >= 75 ? ' is-warn' : ''));
            var hasLuna = Number(usage.luna_keys || 0) > 0;
            var isProd = usage.strategy === 'prod' || Boolean(usage.is_prod_luna);

            if (!hasLuna) {
                var sqPct = document.getElementById('sq-overall-pct');
                if (sqPct) sqPct.textContent = freePct + '%';
                var sqBar = document.getElementById('sq-overall-bar');
                if (sqBar) { sqBar.style.width = clampedFree + '%'; sqBar.className = freeBarClass; }
            }

            var cfPct = 0;
            if (Number(usage.cloudflare_keys || 0) > 0) {
                var neuUsed = Number(usage.neurons_used || 0);
                var neuLimit = Number(usage.neurons_limit || 0);
                cfPct = usage.cloudflare_percent !== undefined
                    ? Number(usage.cloudflare_percent || 0)
                    : (neuLimit > 0 ? Math.min(100, Math.round((neuUsed / neuLimit) * 10000) / 100) : 0);
                var sqCfNeu = document.getElementById('sq-cf-neu');
                if (sqCfNeu) sqCfNeu.innerHTML = '<strong>' + neuUsed.toLocaleString('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '</strong> / ' + neuLimit.toLocaleString('en-US') + ' neu';
                var sqCfPct = document.getElementById('sq-cf-pct');
                if (sqCfPct) sqCfPct.textContent = cfPct + '%';
                var sqCfBar = document.getElementById('sq-cf-bar');
                if (sqCfBar) sqCfBar.style.width = Math.max(0, Math.min(100, cfPct)) + '%';
            }

            var groqPct = 0;
            if (Number(usage.groq_keys || 0) > 0) {
                var tokUsed = Number(usage.groq_tokens_used || 0).toLocaleString('en-US');
                var tokLimit = Number(usage.groq_tokens_limit || 0).toLocaleString('en-US');
                var reqUsed = Number(usage.groq_used || 0).toLocaleString('en-US');
                groqPct = Number(usage.groq_percent || 0);
                var sqGroqTok = document.getElementById('sq-groq-tok');
                if (sqGroqTok) sqGroqTok.innerHTML = '<strong>' + tokUsed + '</strong> / ' + tokLimit + ' tok · ' + reqUsed + ' req';
                var sqGroqPct = document.getElementById('sq-groq-pct');
                if (sqGroqPct) sqGroqPct.textContent = groqPct + '%';
                var sqGroqBar = document.getElementById('sq-groq-bar');
                if (sqGroqBar) sqGroqBar.style.width = Math.max(0, Math.min(100, groqPct)) + '%';
            }

            var lunaPct = Number(usage.luna_percent || 0);
            var lunaCostVnd = Number(usage.luna_cost_vnd || 0);
            var lunaCostUsd = Number(usage.luna_cost_usd || 0);
            var lunaBudgetVnd = Number(usage.luna_budget_vnd || 127500);
            var lunaBudgetUsd = Number(usage.luna_budget_usd || 5);
            var lunaRemainVnd = Number(usage.luna_remaining_vnd || Math.max(0, lunaBudgetVnd - lunaCostVnd));
            var lunaVndPerReq = Number(usage.luna_vnd_per_request || 0);

            if (hasLuna) {
                var lunaUsdStr = lunaCostUsd < 0.01 ? lunaCostUsd.toFixed(4) : lunaCostUsd.toFixed(2);
                var lunaClamped = lunaPct > 0 ? Math.max(1.5, Math.min(100, lunaPct)) : 0;
                var lunaBarClass = 'prog-fill' + (lunaPct >= 100 ? ' is-full' : (lunaPct >= 75 ? ' is-warn' : ''));

                var sqLunaVnd = document.getElementById('sq-luna-vnd');
                if (sqLunaVnd) sqLunaVnd.textContent = '~' + fmtVnd(lunaCostVnd);
                var sqLunaUsd = document.getElementById('sq-luna-usd');
                if (sqLunaUsd) sqLunaUsd.textContent = '($' + lunaUsdStr + ')';
                var sqLunaPct = document.getElementById('sq-luna-pct');
                if (sqLunaPct) sqLunaPct.textContent = lunaPct + '%';
                var sqLunaBar = document.getElementById('sq-luna-bar');
                if (sqLunaBar) { sqLunaBar.style.width = lunaClamped + '%'; sqLunaBar.className = lunaBarClass; }
                var sqLunaRemain = document.getElementById('sq-luna-remain');
                if (sqLunaRemain) sqLunaRemain.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd) + ' / ' + fmtVnd(lunaBudgetVnd) + ' ($' + lunaBudgetUsd + ')';
                var sqLunaTok = document.getElementById('sq-luna-tok');
                if (sqLunaTok) {
                    var reqLabel = Number(usage.luna_used || 0).toLocaleString('en-US') + ' lượt · ' + Number(usage.luna_tokens_used || 0).toLocaleString('en-US') + ' tok';
                    var perReqLabel = lunaVndPerReq > 0 ? ('~' + fmtVnd(lunaVndPerReq) + '/lượt') : '0đ';
                    sqLunaTok.innerHTML = '<span>' + reqLabel + '</span><span>' + perReqLabel + '</span>';
                }
            }

            var kpiPct = document.getElementById('kpi-pool-pct');
            var kpiBar = document.getElementById('kpi-pool-bar');
            var kpiSub = document.getElementById('kpi-pool-sub');
            var mobilePill = document.getElementById('mobile-pool-pill');

            if (hasLuna && isProd) {
                var lunaBarW = lunaPct > 0 ? Math.max(1.5, Math.min(100, lunaPct)) : 0;
                if (kpiPct) kpiPct.innerHTML = '~' + fmtVnd(lunaCostVnd) + ' <span class="kpi-unit">(' + lunaPct + '%)</span>';
                if (kpiBar) { kpiBar.style.width = lunaBarW + '%'; kpiBar.className = 'prog-fill' + (lunaPct >= 100 ? ' is-full' : (lunaPct >= 75 ? ' is-warn' : '')); }
                if (kpiSub) kpiSub.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd) + ' · Free: CF ' + cfPct + '% · Groq ' + groqPct + '%';
                if (mobilePill) mobilePill.textContent = 'Luna ~' + fmtVnd(lunaCostVnd);
            } else {
                if (kpiPct) kpiPct.textContent = freePct + '%';
                if (kpiBar) { kpiBar.style.width = clampedFree + '%'; kpiBar.className = freeBarClass; }
                var parts = [];
                if (Number(usage.cloudflare_keys || 0) > 0) parts.push('CF ' + cfPct + '%');
                if (Number(usage.groq_keys || 0) > 0) parts.push('Groq ' + groqPct + '%');
                if (hasLuna) parts.push('Luna ~' + fmtVnd(lunaCostVnd));
                if (kpiSub && parts.length > 0) kpiSub.textContent = parts.join(' · ');
                if (mobilePill) mobilePill.textContent = 'Pool ' + freePct + '%';
            }
        }

        // === Tab: Quy chuẩn & Lưu trữ — 0ms Live Rule Tester ===
        (function initRulesTester() {
            var input = document.getElementById('rules-test-input');
            var counter = document.getElementById('rules-char-counter');
            var maxLimit = {{ (int) config('cloudflare.max_user_message_chars', 1500) }};

            function updateCounter() {
                if (!input || !counter) return;
                var len = input.value.length;
                counter.textContent = len.toLocaleString('vi-VN') + ' / ' + maxLimit.toLocaleString('vi-VN') + ' ký tự';
                counter.style.color = len > maxLimit ? 'var(--err-fg)' : 'var(--grey-500)';
                counter.style.fontWeight = len > maxLimit ? '700' : '400';
            }

            if (input) {
                input.addEventListener('input', updateCounter);
                input.addEventListener('keydown', function (e) {
                    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                        e.preventDefault();
                        runRulesTester();
                    }
                });
                updateCounter();
            }

            window.fillRulesPreset = function (text, hasMedia) {
                if (!input) return;
                input.value = text;
                var mediaCb = document.getElementById('rules-test-media');
                if (mediaCb) mediaCb.checked = !!hasMedia;
                updateCounter();
                runRulesTester();
            };
        })();

        function escapeRulesHtml(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function runRulesTester() {
            var input = document.getElementById('rules-test-input');
            var mediaCb = document.getElementById('rules-test-media');
            var btn = document.getElementById('rules-test-btn');
            var errBox = document.getElementById('rules-test-error');
            var resBox = document.getElementById('rules-test-result');
            if (!input || !btn) return;

            var msg = input.value || '';
            var hasMedia = !!(mediaCb && mediaCb.checked);
            if (errBox) { errBox.hidden = true; errBox.textContent = ''; }

            btn.disabled = true;
            var prevBtnText = btn.textContent;
            btn.textContent = 'Đang quét 0ms...';

            fetch(@json(route('admin.rules.test')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({ message: msg, has_media: hasMedia })
            })
            .then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    if (errBox) {
                        errBox.textContent = (res.data && res.data.message) ? res.data.message : 'Không thể kiểm tra câu hỏi này.';
                        errBox.hidden = false;
                    }
                    if (resBox) resBox.hidden = true;
                    return;
                }

                var d = res.data;
                var v = d.verdict || {};
                var c = d.checks || {};

                var statusClass = 'is-pass';
                var pillClass = 'pill-cf';
                if (v.status === 'blocked') { statusClass = 'is-blocked'; pillClass = 'pill-err'; }
                else if (v.status === 'fast') { statusClass = 'is-fast'; pillClass = 'pill-ok'; }
                else if (v.status === 'normalize') { statusClass = 'is-normalize'; pillClass = 'pill-warn'; }

                resBox.className = 'rules-verdict-box ' + statusClass;
                var pillEl = document.getElementById('rules-verdict-pill');
                if (pillEl) { pillEl.className = 'pill ' + pillClass; pillEl.textContent = v.stage || 'F1-F4'; }
                var titleEl = document.getElementById('rules-verdict-title');
                if (titleEl) titleEl.textContent = v.title || '';
                var reasonEl = document.getElementById('rules-verdict-reason');
                if (reasonEl) reasonEl.textContent = v.reason || '';
                var msEl = document.getElementById('rules-verdict-ms');
                if (msEl) msEl.textContent = (d.elapsed_ms ?? 0) + ' ms · 0 tok · ' + (d.language || 'VI');

                var grid = document.getElementById('rules-check-grid');
                if (grid) {
                    var cells = [
                        {
                            lbl: 'F1 · Bảo mật Guardrail',
                            val: c.f1_security ? ('Chặn: ' + c.f1_security.label) : 'Sạch (không dính 6 nhóm hack)'
                        },
                        {
                            lbl: 'F1 · Độ dài & Ảnh thuần',
                            val: c.f1_length
                                ? ('Chặn: ' + c.f1_length)
                                : (c.f1_media_only ? 'Chặn: Ảnh thuần (< 12 ký tự)' : ('Hợp lệ (' + d.chars + ' / ' + d.max_chars + ' ký tự)'))
                        },
                        {
                            lbl: 'F2 · Fast-Path 0ms',
                            val: c.f2_fast_path ? ('Trúng: ' + c.f2_fast_path.key) : 'Không trúng (tiếp F3/F4)'
                        },
                        {
                            lbl: 'F3 · Cổng chuẩn hóa tiếng Việt',
                            val: c.f3_typo_trigger ? 'Bật (sẽ gọi Model nhẹ sửa dấu/teencode)' : 'Bỏ qua 0ms (đã chuẩn hoặc bị chặn sớm)'
                        }
                    ];
                    if (c.extracted_name || c.extracted_phone) {
                        cells.push({
                            lbl: 'F0 · Trích xuất Lead',
                            val: [c.extracted_name ? ('Tên: ' + c.extracted_name) : '', c.extracted_phone ? ('SĐT: ' + c.extracted_phone) : ''].filter(Boolean).join(' · ')
                        });
                    }
                    grid.innerHTML = cells.map(function (item) {
                        return '<div class="rules-check-cell">'
                            + '<span class="rules-check-cell-lbl">' + escapeRulesHtml(item.lbl) + '</span>'
                            + '<span class="rules-check-cell-val">' + escapeRulesHtml(item.val) + '</span>'
                            + '</div>';
                    }).join('');
                }
                resBox.hidden = false;
            })
            .catch(function () {
                if (errBox) {
                    errBox.textContent = 'Lỗi kết nối khi gọi bộ kiểm thử 0ms.';
                    errBox.hidden = false;
                }
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = prevBtnText;
            });
        }
