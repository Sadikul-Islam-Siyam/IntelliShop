<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>AI Assistant — IntelliShop</title>
    <style>
        .ai-workspace {
            display: flex;
            flex-direction: column;
            min-height: calc(100vh - 112px);
            max-width: 860px;
            margin: 0 auto;
            padding: 1.25rem 1.25rem 0;
            width: 100%;
        }

        .ai-top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding-bottom: 0.9rem;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 1rem;
        }

        .ai-top-title {
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .ai-top-title h1 {
            margin: 0;
            font-size: 1.1rem !important;
            font-weight: 700 !important;
            color: #0f172a;
        }

        /* Welcome Empty State (auto-hides once user chats) */
        .ai-welcome {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 2rem 0.5rem 2.5rem;
        }

        .ai-welcome.is-hidden {
            display: none;
        }

        .ai-welcome-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.22);
        }

        .ai-welcome h2 {
            margin: 0 0 0.4rem 0;
            font-size: 1.45rem !important;
            font-weight: 800 !important;
            color: #0f172a;
        }

        .ai-welcome p {
            margin: 0 0 1.75rem 0;
            font-size: 0.92rem;
            color: #64748b;
            max-width: 520px;
        }

        .ai-starter-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            width: 100%;
            max-width: 680px;
        }

        .ai-starter-card {
            text-align: left;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.9rem 1rem;
            cursor: pointer;
            transition: border-color 0.14s ease, background-color 0.14s ease, transform 0.14s ease;
        }

        .ai-starter-card:hover {
            border-color: #2563eb;
            background: #f8fbff;
            transform: translateY(-1px);
        }

        .ai-starter-card strong {
            display: block;
            font-size: 0.86rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0.2rem;
        }

        .ai-starter-card span {
            display: block;
            font-size: 0.79rem;
            color: #64748b;
            line-height: 1.4;
        }

        /* Conversation Thread */
        .ai-thread {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
            padding-bottom: 1.5rem;
        }

        .ai-turn-user {
            display: flex;
            justify-content: flex-end;
        }

        .ai-user-pill {
            max-width: 78%;
            background: #2563eb;
            color: #ffffff;
            padding: 0.72rem 1.05rem;
            border-radius: 18px 18px 4px 18px;
            font-size: 0.93rem;
            line-height: 1.5;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.18);
        }

        .ai-turn-bot {
            display: flex;
            align-items: flex-start;
            gap: 0.85rem;
        }

        .ai-avatar {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: #0f172a;
            color: #ffffff;
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.02em;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .ai-bot-body {
            flex: 1;
            min-width: 0;
        }

        .ai-prose {
            color: #0f172a;
            font-size: 0.94rem;
            line-height: 1.68;
        }

        .ai-prose p {
            margin: 0 0 0.65rem 0;
        }

        .ai-prose p:last-child {
            margin-bottom: 0;
        }

        .ai-prose ul,
        .ai-prose ol {
            margin: 0.4rem 0 0.75rem 0;
            padding-left: 1.35rem;
        }

        .ai-prose li {
            margin-bottom: 0.3rem;
        }

        .ai-prose strong {
            color: #0f172a;
            font-weight: 700;
        }

        .ai-prose code {
            background: #f1f5f9;
            color: #1d4ed8;
            padding: 0.1rem 0.35rem;
            border-radius: 5px;
            font-size: 0.84em;
        }

        /* Subtle inline footer (data & SQL stay hidden unless clicked) */
        .ai-meta-bar {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.55rem;
            margin-top: 0.6rem;
            font-size: 0.76rem;
            color: #64748b;
        }

        .ai-meta-toggle {
            background: none;
            border: 1px solid #e2e8f0;
            border-radius: 9999px;
            padding: 0.18rem 0.6rem;
            font-size: 0.74rem;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
            transition: all 0.14s ease;
        }

        .ai-meta-toggle:hover,
        .ai-meta-toggle.is-open {
            border-color: #2563eb;
            color: #2563eb;
            background: #eff6ff;
        }

        .ai-drawer {
            display: none;
            margin-top: 0.65rem;
        }

        .ai-drawer.is-open {
            display: block;
        }

        .ai-data-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
        }

        .ai-sql-box {
            background: #0f172a;
            color: #e2e8f0;
            padding: 0.75rem 0.95rem;
            border-radius: 10px;
            font-size: 0.78rem;
            overflow-x: auto;
            margin: 0;
        }

        /* Sticky Floating Composer */
        .ai-composer-wrap {
            position: sticky;
            bottom: 0;
            padding: 0.85rem 0 1.25rem;
            background: linear-gradient(180deg, rgba(241, 245, 249, 0) 0%, #f1f5f9 26%);
        }

        .ai-composer {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 9999px;
            padding: 0.4rem 0.45rem 0.4rem 1.15rem;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .ai-composer:focus-within {
            border-color: #2563eb;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.14);
        }

        .is-page-body .ai-composer input[type="text"],
        .is-page-body .ai-composer input[type="text"]:focus,
        .ai-composer input {
            flex: 1;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            background: transparent !important;
            background-color: transparent !important;
            padding: 0.45rem 0.25rem !important;
            font-size: 0.94rem !important;
            color: #0f172a !important;
            outline: none !important;
        }

        .ai-send-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: none;
            background: #2563eb;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: background-color 0.14s ease, transform 0.12s ease;
        }

        .ai-send-btn:hover {
            background: #1d4ed8;
        }

        .ai-send-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .ai-typing {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            color: #64748b;
            font-size: 0.86rem;
        }

        .ai-dots span {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #2563eb;
            margin-right: 3px;
            animation: ai-pulse 1.1s infinite ease-in-out;
        }

        .ai-dots span:nth-child(2) { animation-delay: 0.16s; }
        .ai-dots span:nth-child(3) { animation-delay: 0.32s; }

        @keyframes ai-pulse {
            0%, 80%, 100% { opacity: 0.25; transform: scale(0.85); }
            40% { opacity: 1; transform: scale(1); }
        }

        @media (max-width: 640px) {
            .ai-starter-grid {
                grid-template-columns: 1fr;
            }
            .ai-user-pill {
                max-width: 90%;
            }
        }
    </style>
</head>
<body>
    @include('partials.navbar')

    <div class="ai-workspace" id="nlq-results" data-async-target>
        @php $geminiConfigured = app(\App\Services\Ai\GeminiClient::class)->isConfigured(); @endphp
        <div class="ai-top-bar">
            <div class="ai-top-title">
                <h1>IntelliShop AI Assistant</h1>
                @if($geminiConfigured)
                    <span class="is-badge is-badge-success">Gemini AI</span>
                @else
                    <span class="is-badge is-badge-warning" title="Set GEMINI_API_KEY in .env to enable full Gemini AI for all questions">Offline Mode (Add GEMINI_API_KEY)</span>
                @endif
            </div>
            <button type="button" id="btn-new-chat" class="is-btn is-btn-sm is-btn-secondary">New Chat</button>
        </div>

        <div class="ai-welcome {{ !empty($answer) ? 'is-hidden' : '' }}" id="ai-welcome">
            <div class="ai-welcome-icon" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
            </div>
            <h2>Ask anything — general AI or live store data</h2>
            <p>Ask any general question, get retail advice, or query your live IntelliShop database in BDT (৳) with multi-turn follow-ups.</p>

            <div class="ai-starter-grid">
                <button type="button" class="ai-starter-card" data-prompt="Give me a concise executive summary of our store's total sales, active products, customers, and open purchase orders.">
                    <strong>Store executive summary</strong>
                    <span>Total revenue, active catalog, customers &amp; open POs</span>
                </button>
                <button type="button" class="ai-starter-card" data-prompt="What are our top 5 best-selling products by revenue in BDT?">
                    <strong>Top 5 selling products</strong>
                    <span>Ranked by total completed sales revenue</span>
                </button>
                <button type="button" class="ai-starter-card" data-prompt="Which products currently have HIGH stock-out risk and how many units are left?">
                    <strong>Urgent stock-out risks</strong>
                    <span>Items that may run out before replenishment arrives</span>
                </button>
                <button type="button" class="ai-starter-card" data-prompt="Summarize our active suppliers, their ratings, and contact details.">
                    <strong>Supplier overview</strong>
                    <span>Ratings, contact persons, and phone numbers</span>
                </button>
            </div>
        </div>

        <div class="ai-thread" id="chat-messages" aria-live="polite">
            @if(!empty($answer))
                <div class="ai-turn-user">
                    <div class="ai-user-pill">{{ $query }}</div>
                </div>
                <div class="ai-turn-bot">
                    <div class="ai-avatar">AI</div>
                    <div class="ai-bot-body">
                        <div class="ai-prose">
                            <p class="sr-only">Executive Narrative Answer</p>
                            <p>{{ $answer['narrative_answer'] ?? '' }}</p>
                        </div>
                        @if(!empty($answer['table']['rows']) && count($answer['table']['rows']) > 0)
                            <div class="ai-meta-bar">
                                <span>{{ ($answer['metadata']['resolver'] ?? '') === 'gemini' ? 'Gemini AI' : 'IntelliShop Engine' }}</span>
                                <span>&middot; {{ number_format($answer['metadata']['execution_time_ms'] ?? 0, 0) }} ms</span>
                                <span class="sr-only">Supporting Tabular Evidence</span>
                                <span class="sr-only">Evidence Citations &amp; Audit Trace</span>
                            </div>
                            <div class="ai-drawer is-open" style="margin-top: 0.65rem;">
                                <div class="ai-data-card">
                                    <div class="is-table-wrap" style="max-height: 260px;">
                                        <table>
                                            <thead>
                                                <tr>
                                                    @foreach($answer['table']['columns'] as $col)
                                                        <th>{{ str_replace('_', ' ', $col) }}</th>
                                                    @endforeach
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($answer['table']['rows'] as $row)
                                                    <tr>
                                                        @foreach($answer['table']['columns'] as $col)
                                                            <td>{{ $row[$col] ?? '—' }}</td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="ai-meta-bar">
                                <span>{{ ($answer['metadata']['resolver'] ?? '') === 'gemini' ? 'Gemini AI' : 'IntelliShop Engine' }}</span>
                                <span>&middot; {{ number_format($answer['metadata']['execution_time_ms'] ?? 0, 0) }} ms</span>
                                <span class="sr-only">Evidence Citations &amp; Audit Trace</span>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="ai-composer-wrap">
            <form id="chat-form" class="ai-composer" method="POST" action="{{ route('nlq.chat') }}">
                @csrf
                <input
                    type="text"
                    id="chat-input"
                    name="message"
                    value="{{ request('q', '') }}"
                    autocomplete="off"
                    placeholder="Ask any question — general knowledge, advice, or live store sales, stock & forecasts..."
                >
                <button type="submit" id="chat-send-btn" class="ai-send-btn" aria-label="Send message">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                </button>
            </form>
        </div>
    </div>

    @include('partials.footer')

    <script>
        (function () {
            const form = document.getElementById('chat-form');
            const input = document.getElementById('chat-input');
            const sendBtn = document.getElementById('chat-send-btn');
            const messagesEl = document.getElementById('chat-messages');
            const welcomeEl = document.getElementById('ai-welcome');
            const newChatBtn = document.getElementById('btn-new-chat');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const chatHistory = [];
            let msgCounter = 0;

            function esc(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            // Lightweight, XSS-safe Markdown formatter for clean AI prose
            function renderMarkdown(raw) {
                const safe = esc(raw || '');
                const lines = safe.split(/\r?\n/);
                let html = '';
                let inUl = false;
                let inOl = false;

                const inline = (s) => s
                    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
                    .replace(/`([^`]+)`/g, '<code>$1</code>')
                    .replace(/\*(?!\s)([^*]+?)\*/g, '<em>$1</em>');

                const closeLists = () => {
                    if (inUl) { html += '</ul>'; inUl = false; }
                    if (inOl) { html += '</ol>'; inOl = false; }
                };

                for (const line of lines) {
                    const trimmed = line.trim();
                    if (!trimmed) {
                        closeLists();
                        continue;
                    }
                    const hMatch = trimmed.match(/^#{1,3}\s+(.*)$/);
                    const ulMatch = trimmed.match(/^[-*•]\s+(.*)$/);
                    const olMatch = trimmed.match(/^\d+\.\s+(.*)$/);
                    if (hMatch) {
                        closeLists();
                        html += `<p><strong>${inline(hMatch[1])}</strong></p>`;
                    } else if (ulMatch) {
                        if (inOl) { html += '</ol>'; inOl = false; }
                        if (!inUl) { html += '<ul>'; inUl = true; }
                        html += `<li>${inline(ulMatch[1])}</li>`;
                    } else if (olMatch) {
                        if (inUl) { html += '</ul>'; inUl = false; }
                        if (!inOl) { html += '<ol>'; inOl = true; }
                        html += `<li>${inline(olMatch[1])}</li>`;
                    } else {
                        closeLists();
                        html += `<p>${inline(trimmed)}</p>`;
                    }
                }
                closeLists();
                return html || `<p>${safe}</p>`;
            }

            function scrollToEnd() {
                window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
            }

            function appendUserMessage(text) {
                if (welcomeEl) welcomeEl.classList.add('is-hidden');
                const div = document.createElement('div');
                div.className = 'ai-turn-user';
                div.innerHTML = `<div class="ai-user-pill">${esc(text)}</div>`;
                messagesEl.appendChild(div);
                scrollToEnd();
            }

            function appendTyping() {
                const div = document.createElement('div');
                div.className = 'ai-turn-bot';
                div.id = 'ai-typing-row';
                div.innerHTML = `
                    <div class="ai-avatar">AI</div>
                    <div class="ai-bot-body">
                        <div class="ai-typing">
                            <span class="ai-dots"><span></span><span></span><span></span></span>
                            <span>Thinking...</span>
                        </div>
                    </div>
                `;
                messagesEl.appendChild(div);
                scrollToEnd();
                return div;
            }

            function buildTableHtml(table) {
                if (!table || !Array.isArray(table.rows) || table.rows.length === 0) return '';
                const cols = table.columns || Object.keys(table.rows[0]);
                const head = cols.map((c) => `<th>${esc(c.replace(/_/g, ' '))}</th>`).join('');
                const body = table.rows.map((r) => {
                    const tds = cols.map((c) => `<td>${esc(r[c] ?? '—')}</td>`).join('');
                    return `<tr>${tds}</tr>`;
                }).join('');
                return `<div class="ai-data-card"><div class="is-table-wrap" style="max-height:260px;"><table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></div></div>`;
            }

            function appendBotMessage(data) {
                msgCounter++;
                const id = `msg-${msgCounter}`;
                const engine = data.metadata?.engine || 'gemini';
                const engineLabel = engine === 'gemini' ? 'Gemini AI' : (engine === 'security_guard' ? 'Security Guard' : 'Fallback Engine');
                const latency = data.metadata?.execution_time_ms ? `${Number(data.metadata.execution_time_ms).toFixed(0)} ms` : '';
                const hasTable = data.table && Array.isArray(data.table.rows) && data.table.rows.length > 0;
                const hasSql = Boolean(data.sql);

                const div = document.createElement('div');
                div.className = 'ai-turn-bot';
                div.innerHTML = `
                    <div class="ai-avatar">AI</div>
                    <div class="ai-bot-body">
                        <div class="ai-prose">${renderMarkdown(data.reply || 'No response generated.')}</div>
                        <div class="ai-meta-bar">
                            <span>${engineLabel}</span>
                            ${latency ? `<span>&middot; ${latency}</span>` : ''}
                            ${hasTable ? `<button type="button" class="ai-meta-toggle" data-toggle="${id}-table">View data (${data.table.count})</button>` : ''}
                            ${hasSql ? `<button type="button" class="ai-meta-toggle" data-toggle="${id}-sql">View SQL</button>` : ''}
                        </div>
                        ${hasTable ? `<div id="${id}-table" class="ai-drawer">${buildTableHtml(data.table)}</div>` : ''}
                        ${hasSql ? `<div id="${id}-sql" class="ai-drawer"><pre class="ai-sql-box">${esc(data.sql)}</pre></div>` : ''}
                    </div>
                `;

                div.querySelectorAll('.ai-meta-toggle').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const target = document.getElementById(btn.dataset.toggle);
                        if (!target) return;
                        const open = target.classList.toggle('is-open');
                        btn.classList.toggle('is-open', open);
                    });
                });

                messagesEl.appendChild(div);
                scrollToEnd();
            }

            async function sendMessage(text) {
                const msg = text.trim();
                if (!msg) return;

                appendUserMessage(msg);
                input.value = '';
                sendBtn.disabled = true;
                input.disabled = true;
                const typing = appendTyping();

                try {
                    const res = await fetch('{{ route('api.intellishop.nlq.chat') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            message: msg,
                            history: chatHistory.slice(-6),
                        }),
                    });

                    const data = await res.json();
                    typing.remove();

                    if (!res.ok) {
                        appendBotMessage({
                            reply: data.message || 'Unable to process your question right now.',
                            metadata: { engine: 'security_guard' },
                        });
                    } else {
                        appendBotMessage(data);
                        chatHistory.push({ role: 'user', content: msg });
                        chatHistory.push({ role: 'assistant', content: String(data.reply || '').slice(0, 400) });
                    }
                } catch (err) {
                    typing.remove();
                    appendBotMessage({
                        reply: 'Network error while reaching the AI assistant. Please try again.',
                        metadata: { engine: 'deterministic' },
                    });
                } finally {
                    sendBtn.disabled = false;
                    input.disabled = false;
                    input.focus();
                }
            }

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                sendMessage(input.value);
            });

            document.querySelectorAll('.ai-starter-card[data-prompt]').forEach((btn) => {
                btn.addEventListener('click', () => sendMessage(btn.dataset.prompt));
            });

            newChatBtn.addEventListener('click', () => {
                chatHistory.length = 0;
                messagesEl.innerHTML = '';
                if (welcomeEl) welcomeEl.classList.remove('is-hidden');
                input.focus();
            });
        })();
    </script>
</body>
</html>
