@if (auth()->check())
  <div id="monica-ai-assistant"
       data-history-url="{{ route('settings.ai.history') }}"
       data-chat-url="{{ route('settings.ai.chat') }}"
       data-confirm-url="{{ route('settings.ai.confirm') }}"
       data-cancel-url="{{ route('settings.ai.cancel') }}"
       data-csrf="{{ csrf_token() }}"
       data-configured="{{ app(\App\Services\AiAssistant\GeminiApiKey::class)->isConfigured() ? '1' : '0' }}">
    <button type="button" id="monica-ai-toggle" class="monica-ai-toggle" aria-label="{{ trans('app.ai_assistant') }}">
      <img src="{{ asset('img/monica_reverse.svg') }}" width="28" height="30" alt="">
    </button>
    <div id="monica-ai-panel" class="monica-ai-panel" hidden>
      <div class="monica-ai-header" style="display:flex;justify-content:space-between;align-items:center;flex-shrink:0;padding:12px 16px;background:#325776;color:#fff;">
        <span class="monica-ai-header-title">
          <img src="{{ asset('img/monica_reverse.svg') }}" width="22" height="24" alt="">
          <strong>{{ trans('app.ai_assistant') }}</strong>
        </span>
        <button type="button" id="monica-ai-close" aria-label="{{ trans('app.cancel') }}" style="border:0;background:transparent;color:#fff;font-size:22px;cursor:pointer;">&times;</button>
      </div>
      <div id="monica-ai-messages" class="monica-ai-messages">
        <div class="monica-ai-message assistant">{{ trans('app.ai_assistant_greeting') }}</div>
      </div>
      <div id="monica-ai-pending" class="monica-ai-pending" hidden></div>
      <p id="monica-ai-error" class="monica-ai-error" hidden></p>
      <form id="monica-ai-form" class="monica-ai-form">
        <textarea id="monica-ai-draft" rows="3" placeholder="{{ trans('app.ai_assistant_placeholder') }}"></textarea>
        <button type="submit">{{ trans('app.ai_assistant_send') }}</button>
      </form>
    </div>
  </div>
  <style>
    .monica-ai-toggle { position: fixed; right: 24px; bottom: 24px; z-index: 40; width: 52px; height: 52px; border: 0; border-radius: 26px; background: #325776; box-shadow: 0 8px 20px rgba(0,0,0,.18); cursor: pointer; display: flex; align-items: center; justify-content: center; padding: 0; }
    .monica-ai-toggle img { display: block; }
    .monica-ai-panel { position: fixed; right: 24px; bottom: 88px; z-index: 40; width: 352px; max-width: calc(100vw - 32px); height: 512px; max-height: calc(100vh - 112px); display: flex; flex-direction: column; background: #fff; border: 1px solid #dbdbdb; border-radius: 8px; box-shadow: 0 12px 28px rgba(0,0,0,.18); overflow: hidden; }
    .monica-ai-panel[hidden] { display: none !important; }
    .monica-ai-header { display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; padding: 12px 16px; background: #325776; color: #fff; }
    .monica-ai-header-title { display: flex; align-items: center; gap: 8px; }
    .monica-ai-header img { width: 22px; height: 24px; }
    .monica-ai-header button { border: 0; background: transparent; color: #fff; font-size: 22px; cursor: pointer; }
    .monica-ai-messages { flex: 1; min-height: 0; overflow-y: auto; padding: 12px 16px; color: #363636; }
    .monica-ai-message { margin-bottom: 10px; padding: 8px 10px; border-radius: 8px; white-space: pre-wrap; }
    .monica-ai-message.user { margin-left: 32px; background: #325776; color: #fff; }
    .monica-ai-message.assistant { margin-right: 32px; background: #f5f5f5; color: #363636; }
    .monica-ai-message.assistant.pending { color: #6c757d; font-style: italic; }
    .monica-ai-pending { margin: 0 16px 8px; padding: 10px; border: 1px solid #c5d4e0; background: #eef3f7; border-radius: 8px; }
    .monica-ai-pending ul { margin: 8px 0 12px 18px; }
    .monica-ai-pending .actions { display: flex; justify-content: flex-end; gap: 8px; }
    .monica-ai-error { margin: 0 16px 8px; color: #cc0f35; }
    .monica-ai-form { flex-shrink: 0; border-top: 1px solid #ededed; padding: 12px; }
    .monica-ai-form textarea { width: 100%; margin-bottom: 8px; }
    .monica-ai-form button, .monica-ai-pending button { background: #325776; color: #fff; border: 0; border-radius: 4px; padding: 6px 10px; cursor: pointer; }
    .monica-ai-form button:disabled, .monica-ai-form textarea:disabled { opacity: 0.7; cursor: default; }
    .monica-ai-pending .cancel { background: #fff; color: #363636; border: 1px solid #dbdbdb; }
  </style>
  <script>
    (function () {
      var root = document.getElementById('monica-ai-assistant');
      if (!root) return;
      var panel = document.getElementById('monica-ai-panel');
      var messagesEl = document.getElementById('monica-ai-messages');
      var pendingEl = document.getElementById('monica-ai-pending');
      var errorEl = document.getElementById('monica-ai-error');
      var draftEl = document.getElementById('monica-ai-draft');
      var form = document.getElementById('monica-ai-form');
      var sendBtn = form.querySelector('button[type="submit"]');
      var configured = root.getAttribute('data-configured') === '1';
      var pendingAction = null;
      var loaded = false;
      var busy = false;
      var thinkingText = '{{ trans('app.ai_assistant_thinking') }}';

      function setError(message) {
        errorEl.hidden = !message;
        errorEl.textContent = message || '';
      }

      function setBusy(value) {
        busy = value;
        draftEl.disabled = busy || !configured || !!pendingAction;
        if (sendBtn) sendBtn.disabled = draftEl.disabled;
      }

      function appendMessage(role, body, pending) {
        var item = document.createElement('div');
        item.className = 'monica-ai-message ' + role + (pending ? ' pending' : '');
        item.textContent = body;
        messagesEl.appendChild(item);
        messagesEl.scrollTop = messagesEl.scrollHeight;
        return item;
      }

      function render(payload) {
        messagesEl.innerHTML = '';
        (payload.messages || []).forEach(function (message) {
          appendMessage(message.role, message.body, false);
        });
        if (!configured) {
          var notice = document.createElement('p');
          notice.textContent = '{{ trans('app.ai_assistant_not_configured') }}';
          messagesEl.appendChild(notice);
        }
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
              throw new Error('{{ trans('app.ai_assistant_failed') }}');
            }
            if (!response.ok) {
              throw new Error(body.message || '{{ trans('app.ai_assistant_failed') }}');
            }
            return body;
          });
        });
      }

      function readStream(response, onEvent) {
        if (!response.body || !response.body.getReader) {
          return response.text().then(function (text) {
            throw new Error('{{ trans('app.ai_assistant_failed') }}');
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

        return fetch(root.getAttribute('data-chat-url'), {
          method: 'POST',
          headers: {
            'Accept': 'text/event-stream',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': root.getAttribute('data-csrf'),
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: JSON.stringify({ message: message, stream: true })
        }).then(function (response) {
          var type = response.headers.get('content-type') || '';
          if (!response.ok || type.indexOf('text/event-stream') === -1) {
            return response.text().then(function (text) {
              var body = {};
              try { body = text ? JSON.parse(text) : {}; } catch (error) {}
              throw new Error(body.message || '{{ trans('app.ai_assistant_failed') }}');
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
              throw new Error(data.message || '{{ trans('app.ai_assistant_failed') }}');
            }
          }).then(function () {
            if (!finished) {
              throw new Error('{{ trans('app.ai_assistant_failed') }}');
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

      document.getElementById('monica-ai-toggle').onclick = function () {
        panel.hidden = !panel.hidden;
        if (!panel.hidden && !loaded) loadHistory();
      };
      document.getElementById('monica-ai-close').onclick = function () { panel.hidden = true; };
      form.onsubmit = function (event) {
        event.preventDefault();
        submitDraft();
      };
      draftEl.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
        event.preventDefault();
        submitDraft();
      });
    })();
  </script>
@endif
