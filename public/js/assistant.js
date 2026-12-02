document.addEventListener('DOMContentLoaded', () => {
    const widget = document.querySelector('[data-hotel-assistant]');
    if (!widget) return;

    const panel = widget.querySelector('[data-assistant-panel]');
    const opener = widget.querySelector('[data-assistant-open]');
    const closeButton = widget.querySelector('[data-assistant-close]');
    const resetButton = widget.querySelector('[data-assistant-reset]');
    const form = widget.querySelector('[data-assistant-form]');
    const field = form.elements.message;
    const sendButton = widget.querySelector('[data-assistant-send]');
    const log = widget.querySelector('[data-assistant-messages]');
    const suggestions = widget.querySelector('[data-assistant-suggestions]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const conversation = [];

    const scrollToLatest = () => { log.scrollTop = log.scrollHeight; };
    const setOpen = (open) => {
        panel.hidden = !open;
        opener.setAttribute('aria-expanded', String(open));
        if (open) field.focus();
    };

    const addMessage = (role, content, actions = []) => {
        const bubble = document.createElement('div');
        bubble.className = `hotel-assistant__bubble hotel-assistant__bubble--${role}`;
        bubble.textContent = content;
        log.append(bubble);

        const safeActions = actions.filter((action) => {
            try { return new URL(action.url, window.location.origin).origin === window.location.origin; }
            catch { return false; }
        });
        if (safeActions.length) {
            const links = document.createElement('div');
            links.className = 'hotel-assistant__actions';
            safeActions.forEach((action) => {
                const link = document.createElement('a');
                link.href = action.url;
                link.textContent = action.label;
                links.append(link);
            });
            log.append(links);
        }
        scrollToLatest();
        return bubble;
    };

    const send = async (rawText) => {
        const message = rawText.trim();
        if (!message || sendButton.disabled) return;
        addMessage('user', message);
        const history = conversation.slice(-8);
        conversation.push({ role: 'user', content: message });
        suggestions.hidden = true;
        field.value = '';
        sendButton.disabled = true;
        field.disabled = true;
        sendButton.textContent = '…';
        const typing = addMessage('assistant', 'Po mendoj…');
        typing.classList.add('is-typing');

        try {
            const response = await fetch('/api/assistant/chat', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ message, history }),
            });
            const payload = await response.json();
            typing.remove();
            if (!response.ok || payload.success === false) {
                if (payload.error === 'AI_NOT_CONFIGURED') {
                    addMessage('assistant', 'Asistenti AI nuk është konfiguruar. Vendosni një çelës API të vlefshëm në skedarin .env dhe rifilloni serverin.', [
                        { label: 'Kontrollo disponueshmërinë', url: '/availability' },
                        { label: 'Shiko shërbimet', url: '/#services' },
                    ]);
                    return;
                }
                throw new Error(payload.message || 'Nuk u dërgua mesazhi. Provojeni përsëri.');
            }
            const reply = payload.data?.reply;
            if (typeof reply !== 'string' || !reply.trim()) {
                throw new Error('Modeli AI nuk ktheu përgjigje tekstuale. Provojeni përsëri.');
            }
            conversation.push({ role: 'assistant', content: reply });
            addMessage('assistant', reply, payload.data?.actions || []);
        } catch (error) {
            typing.remove();
            addMessage('assistant', error instanceof Error ? error.message : 'Lidhja dështoi. Provojeni përsëri.');
        } finally {
            sendButton.disabled = false;
            field.disabled = false;
            sendButton.textContent = '↑';
            field.focus();
        }
    };

    opener.addEventListener('click', () => setOpen(panel.hidden));
    closeButton.addEventListener('click', () => setOpen(false));
    resetButton.addEventListener('click', () => {
        conversation.length = 0;
        log.replaceChildren();
        addMessage('assistant', 'Biseda u rifillua. Çfarë dëshironi të dini për Hotel Erdi?');
        suggestions.hidden = false;
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        send(field.value);
    });
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
    suggestions.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (button) send(button.textContent);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) setOpen(false);
    });
});
