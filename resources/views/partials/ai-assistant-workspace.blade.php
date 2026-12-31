@php
  $aiLayout = $aiLayout ?? 'overlay';
  $isOverlay = $aiLayout === 'overlay';
@endphp
<div id="monica-ai-assistant"
     class="monica-ai-{{ $aiLayout }}"
     data-layout="{{ $aiLayout }}"
     data-history-url="{{ route('settings.ai.history') }}"
     data-store-url="{{ route('settings.ai.store') }}"
     data-show-url="{{ route('settings.ai.show', ['conversation' => '__ID__']) }}"
     data-chat-url="{{ route('settings.ai.chat') }}"
     data-confirm-url="{{ route('settings.ai.confirm') }}"
     data-cancel-url="{{ route('settings.ai.cancel') }}"
     data-workspace-url="{{ route('assistant.index') }}"
     data-csrf="{{ csrf_token() }}"
     data-configured="{{ app(\App\Services\AiAssistant\GeminiApiKey::class)->isConfigured() ? '1' : '0' }}"
     data-initial-conversation="{{ request('conversation') }}">
  @if ($isOverlay)
    <button type="button" id="monica-ai-toggle" class="monica-ai-toggle" aria-label="{{ trans('app.ai_assistant') }}">
      <img src="{{ asset('img/monica_reverse.svg') }}" width="28" height="30" alt="">
    </button>
    <div id="monica-ai-backdrop" class="monica-ai-backdrop" hidden></div>
  @endif
  <div id="monica-ai-panel" class="monica-ai-panel" @if ($isOverlay) hidden @endif>
    <aside class="monica-ai-sidebar">
      <button type="button" id="monica-ai-new" class="monica-ai-new">{{ trans('app.ai_assistant_new_conversation') }}</button>
      <div id="monica-ai-conversations" class="monica-ai-conversations"></div>
    </aside>
    <div class="monica-ai-main">
      <div class="monica-ai-header">
        <span class="monica-ai-header-title">
          <img src="{{ asset('img/monica_reverse.svg') }}" width="22" height="24" alt="">
          <strong>{{ trans('app.ai_assistant') }}</strong>
        </span>
        <span class="monica-ai-header-actions">
          @if ($isOverlay)
            <a id="monica-ai-expand" class="monica-ai-expand" href="{{ route('assistant.index') }}" aria-label="{{ trans('app.ai_assistant_expand') }}">{{ trans('app.ai_assistant_expand') }}</a>
            <button type="button" id="monica-ai-close" aria-label="{{ trans('app.cancel') }}">&times;</button>
          @endif
        </span>
      </div>
      <div id="monica-ai-messages" class="monica-ai-messages"></div>
      <div id="monica-ai-pending" class="monica-ai-pending" hidden></div>
      <p id="monica-ai-error" class="monica-ai-error" hidden></p>
      <form id="monica-ai-form" class="monica-ai-form">
        <textarea id="monica-ai-draft" rows="3" placeholder="{{ trans('app.ai_assistant_placeholder') }}"></textarea>
        <button type="submit">{{ trans('app.ai_assistant_send') }}</button>
        <div id="monica-ai-usage" class="monica-ai-usage" title="">
          <span id="monica-ai-usage-label"></span>
        </div>
      </form>
    </div>
  </div>
</div>
<style>
  .monica-ai-toggle { position: fixed; right: 24px; bottom: 24px; z-index: 40; width: 52px; height: 52px; border: 0; border-radius: 26px; background: #325776; box-shadow: 0 8px 20px rgba(0,0,0,.18); cursor: pointer; display: flex; align-items: center; justify-content: center; padding: 0; }
  .monica-ai-toggle img { display: block; }
  .monica-ai-backdrop { position: fixed; inset: 0; z-index: 39; background: rgba(24, 37, 51, 0.35); }
  .monica-ai-backdrop[hidden] { display: none !important; }
  .monica-ai-panel { display: flex; flex-direction: row; min-height: 0; overflow: hidden; background: #fff; }
  .monica-ai-overlay .monica-ai-panel { position: fixed; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 40; width: min(96vw, 72rem); height: min(92vh, 52rem); border: 1px solid #dbdbdb; border-radius: 8px; box-shadow: 0 12px 28px rgba(0,0,0,.18); }
  .monica-ai-overlay .monica-ai-panel[hidden] { display: none !important; }
  .monica-ai-page { flex: 1 1 auto; display: flex; flex-direction: column; min-height: 0; }
  .monica-ai-page .monica-ai-panel { flex: 1; border-top: 1px solid #dbdbdb; }
  .monica-ai-sidebar { width: 220px; flex-shrink: 0; display: flex; flex-direction: column; background: #f7f9fb; border-right: 1px solid #dbdbdb; }
  .monica-ai-new { margin: 12px; padding: 8px 10px; border: 1px solid #c5d4e0; border-radius: 4px; background: #fff; color: #325776; cursor: pointer; font-weight: 600; }
  .monica-ai-new:disabled { opacity: 0.45; cursor: default; }
  .monica-ai-conversations { flex: 1; min-height: 0; overflow-y: auto; padding: 0 8px 12px; }
  .monica-ai-conversation { display: block; width: 100%; text-align: left; border: 0; background: transparent; padding: 8px 10px; border-radius: 6px; cursor: pointer; color: #363636; }
  .monica-ai-conversation:hover { background: #eef3f7; }
  .monica-ai-conversation.active { background: #e4edf4; }
  .monica-ai-conversation-title { display: block; font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .monica-ai-conversation-meta { display: block; font-size: 11px; color: #6c757d; margin-top: 2px; }
  .monica-ai-empty-list { padding: 8px 10px; color: #6c757d; font-size: 13px; }
  .monica-ai-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
  .monica-ai-header { display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; padding: 12px 16px; background: #325776; color: #fff; }
  .monica-ai-header-title { display: flex; align-items: center; gap: 8px; }
  .monica-ai-header img { width: 22px; height: 24px; }
  .monica-ai-header-actions { display: flex; align-items: center; gap: 12px; }
  .monica-ai-header button, .monica-ai-expand { border: 0; background: transparent; color: #fff; font-size: 14px; cursor: pointer; text-decoration: none; }
  .monica-ai-header button { font-size: 22px; }
  .monica-ai-messages { flex: 1; min-height: 0; overflow-y: auto; padding: 12px 16px; color: #363636; }
  .monica-ai-message { margin-bottom: 10px; padding: 8px 10px; border-radius: 8px; }
  .monica-ai-message.user { margin-left: 32px; background: #325776; color: #fff; white-space: pre-wrap; }
  .monica-ai-message.assistant { margin-right: 32px; background: #f5f5f5; color: #363636; white-space: pre-wrap; }
  .monica-ai-message.assistant.markdown { white-space: normal; }
  .monica-ai-message.assistant.markdown p { margin: 0 0 0.6em; }
  .monica-ai-message.assistant.markdown p:last-child { margin-bottom: 0; }
  .monica-ai-message.assistant.markdown h1, .monica-ai-message.assistant.markdown h2, .monica-ai-message.assistant.markdown h3 { margin: 0 0 0.5em; font-size: 1.05em; }
  .monica-ai-message.assistant.markdown ul, .monica-ai-message.assistant.markdown ol { margin: 0 0 0.6em 1.2em; }
  .monica-ai-message.assistant.markdown code { font-size: 0.9em; background: #e8e8e8; padding: 0 4px; border-radius: 3px; }
  .monica-ai-message.assistant.markdown pre { overflow-x: auto; background: #e8e8e8; padding: 8px; border-radius: 4px; }
  .monica-ai-message.assistant.markdown pre code { padding: 0; background: transparent; }
  .monica-ai-message.assistant.markdown a { color: #325776; }
  .monica-ai-message.assistant.pending { color: #6c757d; font-style: italic; }
  .monica-ai-pending { margin: 0 16px 8px; padding: 10px; border: 1px solid #c5d4e0; background: #eef3f7; border-radius: 8px; }
  .monica-ai-pending ul { margin: 8px 0 12px 18px; }
  .monica-ai-pending .actions { display: flex; justify-content: flex-end; gap: 8px; }
  .monica-ai-error { margin: 0 16px 8px; color: #cc0f35; }
  .monica-ai-form { flex-shrink: 0; border-top: 1px solid #ededed; padding: 10px 12px 6px; }
  .monica-ai-form textarea { width: 100%; margin-bottom: 8px; }
  .monica-ai-form button, .monica-ai-pending button { background: #325776; color: #fff; border: 0; border-radius: 4px; padding: 6px 10px; cursor: pointer; }
  .monica-ai-form button:disabled, .monica-ai-form textarea:disabled { opacity: 0.7; cursor: default; }
  .monica-ai-pending .cancel { background: #fff; color: #363636; border: 1px solid #dbdbdb; }
  .monica-ai-usage { margin-top: 6px; padding: 0; border: 0; font-size: 11px; line-height: 1.2; color: #9aa3ad; }
  @media (max-width: 640px) {
    .monica-ai-sidebar { width: 148px; }
    .monica-ai-overlay .monica-ai-panel { width: min(96vw, 72rem); height: min(92vh, 52rem); }
  }
</style>
<script>
  (function () {
    var root = document.getElementById('monica-ai-assistant');
    if (!root) return;
    var layout = root.getAttribute('data-layout');
    var panel = document.getElementById('monica-ai-panel');
    var backdrop = document.getElementById('monica-ai-backdrop');
    var messagesEl = document.getElementById('monica-ai-messages');
    var pendingEl = document.getElementById('monica-ai-pending');
    var errorEl = document.getElementById('monica-ai-error');
    var draftEl = document.getElementById('monica-ai-draft');
    var form = document.getElementById('monica-ai-form');
    var sendBtn = form.querySelector('button[type="submit"]');
    var listEl = document.getElementById('monica-ai-conversations');
    var usageEl = document.getElementById('monica-ai-usage');
    var usageLabel = document.getElementById('monica-ai-usage-label');
    var expandEl = document.getElementById('monica-ai-expand');
    var newBtn = document.getElementById('monica-ai-new');
    var configured = root.getAttribute('data-configured') === '1';
    var pendingAction = null;
    var loaded = false;
    var busy = false;
    var conversationId = null;
    var currentIsBlank = true;
    var payloadMessageCount = 0;
    var conversations = [];
    var thinkingText = {!! json_encode(trans('app.ai_assistant_thinking')) !!};
    var greetingText = {!! json_encode(trans('app.ai_assistant_greeting')) !!};
    var untitledText = {!! json_encode(trans('app.ai_assistant_new_conversation')) !!};
    var emptyListText = {!! json_encode(trans('app.ai_assistant_empty_list')) !!};
    var remainingTemplate = {!! json_encode(trans('app.ai_assistant_remaining_context')) !!};
    var remainingTitleTemplate = {!! json_encode(trans('app.ai_assistant_remaining_context_title')) !!};
    var failedText = {!! json_encode(trans('app.ai_assistant_failed')) !!};
    var notConfiguredText = {!! json_encode(trans('app.ai_assistant_not_configured')) !!};

    function setError(message) {
      errorEl.hidden = !message;
      errorEl.textContent = message || '';
    }

    function setBusy(value) {
      busy = value;
      draftEl.disabled = busy || !configured || !!pendingAction;
      if (sendBtn) sendBtn.disabled = draftEl.disabled;
    }

    function updateExpandHref() {
      if (!expandEl) return;
      var url = root.getAttribute('data-workspace-url');
      if (conversationId) {
        url += (url.indexOf('?') === -1 ? '?' : '&') + 'conversation=' + encodeURIComponent(conversationId);
      }
      expandEl.setAttribute('href', url);
    }

    function renderUsage(usage) {
      var percent = usage && typeof usage.remaining_percent === 'number' ? usage.remaining_percent : 100;
      var used = usage && usage.used ? usage.used : 0;
      var limit = usage && usage.limit ? usage.limit : 0;
      usageLabel.textContent = remainingTemplate.replace(':percent', String(percent));
      usageEl.title = remainingTitleTemplate
        .replace(':used', Number(used).toLocaleString())
        .replace(':limit', Number(limit).toLocaleString());
    }

    function renderSidebar() {
      listEl.innerHTML = '';
      if (!conversations.length) {
        var empty = document.createElement('p');
        empty.className = 'monica-ai-empty-list';
        empty.textContent = emptyListText;
        listEl.appendChild(empty);
        return;
      }
      conversations.forEach(function (item) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'monica-ai-conversation' + (item.id === conversationId ? ' active' : '');
        button.setAttribute('data-id', item.id);
        var title = document.createElement('span');
        title.className = 'monica-ai-conversation-title';
        title.textContent = item.title || untitledText;
        var meta = document.createElement('span');
        meta.className = 'monica-ai-conversation-meta';
        meta.textContent = item.updated_at ? new Date(item.updated_at).toLocaleString() : '';
        button.appendChild(title);
        button.appendChild(meta);
        button.onclick = function () { loadConversation(item.id); };
        listEl.appendChild(button);
      });
    }

    function appendMessage(role, body, pending, html) {
      var item = document.createElement('div');
      item.className = 'monica-ai-message ' + role + (pending ? ' pending' : '');
      if (role === 'assistant' && html) {
        item.className += ' markdown';
        item.innerHTML = html;
      } else {
        item.textContent = body;
      }
      messagesEl.appendChild(item);
      messagesEl.scrollTop = messagesEl.scrollHeight;
      return item;
    }

    function updateNewButton() {
      currentIsBlank = !loaded || payloadMessageCount === 0;
      if (newBtn) newBtn.disabled = currentIsBlank;
    }

    function renderMessages(payload) {
      messagesEl.innerHTML = '';
      var messages = payload.messages || [];
      payloadMessageCount = messages.length;
      if (messages.length === 0) {
        appendMessage('assistant', greetingText, false, null);
      } else {
        messages.forEach(function (message) {
          appendMessage(message.role, message.body, false, message.role === 'assistant' ? message.body_html : null);
        });
      }
      if (!configured) {
        var notice = document.createElement('p');
        notice.textContent = notConfiguredText;
        messagesEl.appendChild(notice);
      }
    }

    function renderPending(payload) {
      pendingAction = payload.pending_action;
      if (pendingAction) {
        pendingEl.hidden = false;
        pendingEl.innerHTML = '<strong>{{ trans('app.ai_assistant_confirm_title') }}</strong><ul></ul><div class="actions"><button type="button" class="cancel">{{ trans('app.cancel') }}</button><button type="button" class="confirm">{{ trans('app.confirm') }}</button></div>';
        var list = pendingEl.querySelector('ul');
        (pendingAction.summaries || []).forEach(function (summary) {
          var li = document.createElement('li');
          li.textContent = summary;
          list.appendChild(li);
        });
        pendingEl.querySelector('.cancel').onclick = function () { post(root.getAttribute('data-cancel-url'), { pending_action_id: pendingAction.id }); };
        pendingEl.querySelector('.confirm').onclick = function () { post(root.getAttribute('data-confirm-url'), { pending_action_id: pendingAction.id }); };
      } else {
        pendingEl.hidden = true;
        pendingEl.innerHTML = '';
      }
    }

    function render(payload) {
      conversations = payload.conversations || conversations;
      conversationId = payload.conversation_id || null;
      renderSidebar();
      renderMessages(payload);
      renderPending(payload);
      renderUsage(payload.usage);
      updateExpandHref();
      updateNewButton();
      messagesEl.scrollTop = messagesEl.scrollHeight;
      setBusy(false);
    }

    function request(url, options) {
      setError('');
      return fetch(url, Object.assign({
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': root.getAttribute('data-csrf'),
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin'
      }, options || {})).then(function (response) {
        return response.text().then(function (text) {
          var body = {};
          try {
            body = text ? JSON.parse(text) : {};
          } catch (error) {
            throw new Error(failedText);
          }
          if (!response.ok) {
            throw new Error(body.message || failedText);
          }
          return body;
        });
      });
    }

    function readStream(response, onEvent) {
      if (!response.body || !response.body.getReader) {
        return response.text().then(function () {
          throw new Error(failedText);
        });
      }
      var reader = response.body.getReader();
      var decoder = new TextDecoder();
      var buffer = '';

      function consume(block) {
        var event = 'message';
        var data = '';
        block.split('\n').forEach(function (line) {
          if (line.indexOf('event:') === 0) event = line.slice(6).trim();
          if (line.indexOf('data:') === 0) data += line.slice(5).trim();
        });
        if (!data) return;
        onEvent(event, JSON.parse(data));
      }

      function pump() {
        return reader.read().then(function (result) {
          buffer += decoder.decode(result.value || new Uint8Array(), { stream: !result.done });
          var parts = buffer.split('\n\n');
          buffer = parts.pop();
          parts.forEach(consume);
          if (result.done) {
            if (buffer.trim()) consume(buffer);
            return;
          }
          return pump();
        });
      }

      return pump();
    }

    function loadHistory() {
      return request(root.getAttribute('data-history-url')).then(function (body) {
        loaded = true;
        render(body.data || {});
      }).catch(function (error) {
        setError(error.message);
      });
    }

    function showUrl(id) {
      return root.getAttribute('data-show-url').replace('__ID__', encodeURIComponent(id));
    }

    function loadConversation(id) {
      if (!id || (id === conversationId && loaded && !busy)) {
        return Promise.resolve();
      }
      return request(showUrl(id)).then(function (body) {
        loaded = true;
        render(body.data || {});
      }).catch(function (error) {
        setError(error.message);
      });
    }

    function createConversation() {
      if (currentIsBlank) return Promise.resolve();
      setBusy(true);
      return request(root.getAttribute('data-store-url'), { method: 'POST', body: '{}' }).then(function (body) {
        loaded = true;
        render(body.data || {});
      }).catch(function (error) {
        setBusy(false);
        setError(error.message);
      });
    }

    function ensureConversation() {
      if (conversationId) return Promise.resolve(conversationId);
      return request(root.getAttribute('data-store-url'), { method: 'POST', body: '{}' }).then(function (body) {
        var data = body.data || {};
        conversations = data.conversations || conversations;
        conversationId = data.conversation_id || null;
        renderSidebar();
        updateExpandHref();
        renderUsage(data.usage);
        return conversationId;
      });
    }

    function post(url, payload) {
      setBusy(true);
      appendMessage('assistant', thinkingText, true);
      request(url, { method: 'POST', body: JSON.stringify(payload) }).then(function (body) {
        render(body.data || {});
      }).catch(function (error) {
        var message = error.message;
        setBusy(false);
        loadHistory().then(function () {
          setError(message);
        });
      });
    }

    function streamChat(message) {
      setBusy(true);
      appendMessage('user', message, false);
      var assistantEl = appendMessage('assistant', thinkingText, true);
      var streamed = '';

      return ensureConversation().then(function (id) {
        if (!id) throw new Error(failedText);
        return fetch(root.getAttribute('data-chat-url'), {
          method: 'POST',
          headers: {
            'Accept': 'text/event-stream',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': root.getAttribute('data-csrf'),
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: JSON.stringify({ conversation_id: id, message: message, stream: true })
        });
      }).then(function (response) {
        var type = response.headers.get('content-type') || '';
        if (!response.ok || type.indexOf('text/event-stream') === -1) {
          return response.text().then(function (text) {
            var body = {};
            try { body = text ? JSON.parse(text) : {}; } catch (error) {}
            throw new Error(body.message || failedText);
          });
        }

        var finished = false;
        return readStream(response, function (event, data) {
          if (event === 'status' && !streamed) {
            assistantEl.textContent = data.message || thinkingText;
            messagesEl.scrollTop = messagesEl.scrollHeight;
          }
          if (event === 'delta' && data.text) {
            streamed += data.text;
            assistantEl.className = 'monica-ai-message assistant';
            assistantEl.textContent = streamed;
            messagesEl.scrollTop = messagesEl.scrollHeight;
          }
          if (event === 'done') {
            finished = true;
            render(data.data || {});
          }
          if (event === 'error') {
            throw new Error(data.message || failedText);
          }
        }).then(function () {
          if (!finished) {
            throw new Error(failedText);
          }
        });
      }).catch(function (error) {
        var text = error.message;
        if (!draftEl.value) draftEl.value = message;
        setBusy(false);
        loadHistory().then(function () {
          setError(text);
        });
      });
    }

    function submitDraft() {
      var message = draftEl.value.trim();
      if (!message || !configured || pendingAction || busy) return;
      draftEl.value = '';
      setError('');
      streamChat(message);
    }

    function openOverlay() {
      panel.hidden = false;
      if (backdrop) backdrop.hidden = false;
      if (!loaded) loadHistory();
    }

    function closeOverlay() {
      panel.hidden = true;
      if (backdrop) backdrop.hidden = true;
    }

    var toggle = document.getElementById('monica-ai-toggle');
    if (toggle) toggle.onclick = function () {
      if (panel.hidden) openOverlay();
      else closeOverlay();
    };
    var closeBtn = document.getElementById('monica-ai-close');
    if (closeBtn) closeBtn.onclick = closeOverlay;
    if (backdrop) backdrop.onclick = closeOverlay;
    document.getElementById('monica-ai-new').onclick = function () { createConversation(); };
    form.onsubmit = function (event) {
      event.preventDefault();
      submitDraft();
    };
    draftEl.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
      event.preventDefault();
      submitDraft();
    });

    renderUsage({ remaining_percent: 100, used: 0, limit: 0 });
    updateNewButton();
    if (layout === 'page') {
      var initial = root.getAttribute('data-initial-conversation');
      if (initial) loadConversation(initial);
      else loadHistory();
    } else {
      renderMessages({ messages: [] });
      updateNewButton();
    }
  })();
</script>
