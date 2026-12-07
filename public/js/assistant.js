(function () {
    'use strict';

    function pad(value) {
        return value < 10 ? '0' + value : String(value);
    }

    function formatTime(date) {
        return pad(date.getHours()) + ':' + pad(date.getMinutes());
    }

    function initAssistant() {
        const root = document.querySelector('[data-assistant]');

        if (!root) {
            return;
        }

        const scroll = root.querySelector('[data-assistant-scroll]');
        const messages = root.querySelector('[data-assistant-messages]');
        const welcome = root.querySelector('[data-assistant-welcome]');
        const form = root.querySelector('[data-assistant-form]');
        const input = root.querySelector('[data-assistant-input]');
        const send = root.querySelector('[data-assistant-send]');
        const clear = root.querySelector('[data-assistant-clear]');
        const counter = root.querySelector('[data-assistant-count]');
        const suggestions = root.querySelectorAll('[data-assistant-suggestion]');
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');

        if (!form || !messages || !input || !send) {
            return;
        }

        const endpoint = (root.getAttribute('data-endpoint') || '').trim();
        const userInitials = root.getAttribute('data-user-initials') || 'M';
        const maxLength = input.getAttribute('maxlength');

        let pending = false;
        let typingRow = null;
        let generation = 0;

        function scrollToBottom() {
            if (scroll) {
                scroll.scrollTop = scroll.scrollHeight;
            }
        }

        function updateSendState() {
            const hasText = input.value.trim().length > 0;
            send.disabled = pending || !hasText;

            if (counter) {
                counter.textContent = input.value.length > 0 && maxLength
                    ? input.value.length + ' / ' + maxLength
                    : '';
            }
        }

        function autoGrow() {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 160) + 'px';
        }

        function hideWelcome() {
            if (welcome) {
                welcome.classList.add('d-none');
            }
        }

        function showWelcome() {
            if (welcome) {
                welcome.classList.remove('d-none');
            }
        }

        function buildAvatar(kind) {
            const avatar = document.createElement('span');
            avatar.className = 'teamo-assistant-msg-avatar ' + (kind === 'user' ? 'is-user' : 'is-ai');
            avatar.setAttribute('aria-hidden', 'true');

            if (kind === 'user') {
                avatar.textContent = userInitials;
            } else {
                const icon = document.createElement('i');
                icon.className = 'bi ' + (kind === 'notice' ? 'bi-info-circle' : 'bi-stars');
                avatar.appendChild(icon);
            }

            return avatar;
        }

        function appendInlineText(container, value) {
            const parts = String(value).split(/(\*\*[^*]+\*\*)/g);

            parts.forEach(function (part) {
                if (part.startsWith('**') && part.endsWith('**')) {
                    const strong = document.createElement('strong');
                    strong.textContent = part.slice(2, -2);
                    container.appendChild(strong);
                    return;
                }

                container.appendChild(document.createTextNode(part));
            });
        }

        function tableCells(line) {
            return line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(function (cell) {
                return cell.trim();
            });
        }

        function isTableSeparator(line) {
            return /^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)+\|?\s*$/.test(line);
        }

        function badgeClass(value) {
            const normalized = String(value).toLowerCase();

            if (normalized.includes('bloqu')) {
                return 'is-blocked';
            }

            if (normalized.includes('retard') || normalized.includes('urgent')) {
                return 'is-danger';
            }

            if (normalized.includes('termin') || normalized.includes('faible')) {
                return 'is-success';
            }

            if (normalized.includes('cours') || normalized.includes('moyenne')) {
                return 'is-progress';
            }

            return 'is-neutral';
        }

        function shouldBadge(header) {
            const normalized = String(header).toLowerCase();

            return normalized.includes('statut') || normalized.includes('priorit');
        }

        function appendTable(container, lines) {
            const headers = tableCells(lines[0]);
            const wrapper = document.createElement('div');
            wrapper.className = 'teamo-assistant-table-wrap';

            const table = document.createElement('table');
            table.className = 'teamo-assistant-table';
            const thead = document.createElement('thead');
            const headerRow = document.createElement('tr');

            headers.forEach(function (header) {
                const cell = document.createElement('th');
                cell.scope = 'col';
                cell.textContent = header;
                headerRow.appendChild(cell);
            });

            thead.appendChild(headerRow);
            table.appendChild(thead);

            const tbody = document.createElement('tbody');
            lines.slice(2).forEach(function (line) {
                if (!line.includes('|')) {
                    return;
                }

                const row = document.createElement('tr');
                tableCells(line).forEach(function (value, index) {
                    const cell = document.createElement('td');

                    if (shouldBadge(headers[index] || '')) {
                        const badge = document.createElement('span');
                        badge.className = 'teamo-assistant-response-badge ' + badgeClass(value);
                        badge.textContent = value;
                        cell.appendChild(badge);
                    } else {
                        appendInlineText(cell, value);
                    }

                    row.appendChild(cell);
                });
                tbody.appendChild(row);
            });

            table.appendChild(tbody);
            wrapper.appendChild(table);
            container.appendChild(wrapper);
        }

        function renderAssistantReply(container, text) {
            const lines = String(text).replace(/\r/g, '').split('\n');
            const title = document.createElement('h3');
            title.className = 'teamo-assistant-response-title';
            title.textContent = 'Réponse de l’assistant';
            container.appendChild(title);

            const statistics = document.createElement('div');
            statistics.className = 'teamo-assistant-statistics';

            for (let index = 0; index < lines.length; index += 1) {
                const line = lines[index].trim();

                if (!line) {
                    continue;
                }

                if (line.startsWith('#')) {
                    title.textContent = line.replace(/^#+\s*/, '');
                    continue;
                }

                const statistic = line.replace(/^[-*]\s+/, '').match(/^\*\*([^*]+)\*\*\s*:\s*(.+)$/);
                if (statistic) {
                    const card = document.createElement('div');
                    card.className = 'teamo-assistant-stat-card';

                    const label = document.createElement('span');
                    label.className = 'teamo-assistant-stat-label';
                    label.textContent = statistic[1].trim();

                    const value = document.createElement('strong');
                    value.className = 'teamo-assistant-stat-value';
                    value.textContent = statistic[2].trim();

                    card.appendChild(label);
                    card.appendChild(value);
                    statistics.appendChild(card);
                    continue;
                }

                if (line.includes('|') && index + 1 < lines.length && isTableSeparator(lines[index + 1])) {
                    const tableLines = [line, lines[index + 1]];
                    index += 2;

                    while (index < lines.length && lines[index].includes('|')) {
                        tableLines.push(lines[index]);
                        index += 1;
                    }

                    index -= 1;
                    appendTable(container, tableLines);
                    continue;
                }

                const paragraph = document.createElement('p');
                paragraph.className = container.querySelector('p')
                    ? 'teamo-assistant-response-text'
                    : 'teamo-assistant-response-intro';
                appendInlineText(paragraph, line.replace(/^[-*]\s+/, ''));
                container.appendChild(paragraph);
            }

            if (statistics.childElementCount > 0) {
                container.insertBefore(statistics, title.nextSibling);
            }
        }

        function appendMessage(kind, text) {
            hideWelcome();

            const row = document.createElement('div');
            row.className = 'teamo-assistant-msg is-' + kind;

            const body = document.createElement('div');
            body.className = 'teamo-assistant-msg-body';

            const bubble = document.createElement('div');
            bubble.className = 'teamo-assistant-bubble';
            if (kind === 'assistant') {
                renderAssistantReply(bubble, text);
            } else {
                bubble.textContent = text;
            }

            const meta = document.createElement('div');
            meta.className = 'teamo-assistant-meta';

            const time = document.createElement('span');
            time.textContent = formatTime(new Date());
            meta.appendChild(time);

            if (kind === 'notice') {
                const tag = document.createElement('span');
                tag.className = 'teamo-assistant-meta-tag';
                tag.textContent = 'Service non connecté';
                meta.appendChild(tag);
            }

            body.appendChild(bubble);
            body.appendChild(meta);
            row.appendChild(buildAvatar(kind));
            row.appendChild(body);
            messages.appendChild(row);

            scrollToBottom();
        }

        function showTyping() {
            hideTyping();

            const row = document.createElement('div');
            row.className = 'teamo-assistant-msg is-ai';

            const body = document.createElement('div');
            body.className = 'teamo-assistant-msg-body';

            const bubble = document.createElement('div');
            bubble.className = 'teamo-assistant-bubble teamo-assistant-typing';
            bubble.setAttribute('role', 'status');
            bubble.setAttribute('aria-label', 'L’assistant prépare une réponse');

            for (let i = 0; i < 3; i++) {
                bubble.appendChild(document.createElement('span'));
            }

            body.appendChild(bubble);
            row.appendChild(buildAvatar('ai'));
            row.appendChild(body);
            messages.appendChild(row);

            typingRow = row;
            scrollToBottom();
        }

        function hideTyping() {
            if (typingRow && typingRow.parentNode) {
                typingRow.parentNode.removeChild(typingRow);
            }

            typingRow = null;
        }

        function finishPending() {
            pending = false;
            hideTyping();
            updateSendState();
        }

        function requestReply(text, requestGeneration) {
            if (!endpoint) {
                window.setTimeout(function () {
                    if (!pending || requestGeneration !== generation) {
                        return;
                    }

                    finishPending();
                    appendMessage(
                        'notice',
                        'L’assistant IA n’est pas encore connecté. Votre message a bien été pris en compte par l’interface : la réponse s’affichera ici dès que le service sera activé.'
                    );
                }, 1100);

                return;
            }

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfMeta ? csrfMeta.getAttribute('content') : ''
                },
                credentials: 'same-origin',
                body: JSON.stringify({ message: text })
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Request failed');
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (requestGeneration !== generation) {
                        return;
                    }

                    const reply = data && (data.reply || data.message);
                    finishPending();

                    if (reply) {
                        appendMessage('assistant', String(reply));
                        return;
                    }

                    appendMessage('notice', 'La réponse de l’assistant est vide.');
                })
                .catch(function () {
                    if (requestGeneration !== generation) {
                        return;
                    }

                    finishPending();
                    appendMessage(
                        'notice',
                        'Impossible de joindre le service IA pour le moment. Veuillez réessayer.'
                    );
                });
        }

        function sendMessage(text) {
            const value = (text || '').trim();

            if (!value || pending) {
                return;
            }

            appendMessage('user', value);
            input.value = '';
            autoGrow();
            pending = true;
            updateSendState();
            showTyping();
            requestReply(value, generation);
        }

        function clearConversation() {
            generation += 1;
            pending = false;
            hideTyping();
            messages.replaceChildren();
            showWelcome();
            input.value = '';
            autoGrow();
            updateSendState();

            if (scroll) {
                scroll.scrollTop = 0;
            }

            input.focus();
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            sendMessage(input.value);
        });

        input.addEventListener('input', function () {
            autoGrow();
            updateSendState();
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();

                if (!send.disabled) {
                    sendMessage(input.value);
                }
            }
        });

        suggestions.forEach(function (button) {
            button.addEventListener('click', function () {
                const question = button.getAttribute('data-question') || button.textContent.trim();
                sendMessage(question);
            });
        });

        if (clear) {
            clear.addEventListener('click', clearConversation);
        }

        autoGrow();
        updateSendState();
    }

    document.addEventListener('DOMContentLoaded', initAssistant);
})();
