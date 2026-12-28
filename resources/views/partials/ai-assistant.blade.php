@if (auth()->check() && auth()->user()->admin)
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
      <div class="monica-ai-header">
        <span class="monica-ai-header-title">
          <img src="{{ asset('img/monica_reverse.svg') }}" width="22" height="24" alt="">
          <strong>{{ trans('app.ai_assistant') }}</strong>
        </span>
        <button type="button" id="monica-ai-close" aria-label="{{ trans('app.cancel') }}">&times;</button>
      </div>
      <div id="monica-ai-messages" class="monica-ai-messages"></div>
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
    .monica-ai-panel { position: fixed; right: 24px; bottom: 88px; z-index: 40; width: 352px; max-width: calc(100vw - 32px); height: 512px; display: flex; flex-direction: column; background: #fff; border: 1px solid #dbdbdb; border-radius: 8px; box-shadow: 0 12px 28px rgba(0,0,0,.18); overflow: hidden; }
    .monica-ai-header { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #325776; color: #fff; }
    .monica-ai-header-title { display: flex; align-items: center; gap: 8px; }
    .monica-ai-header button { border: 0; background: transparent; color: #fff; font-size: 22px; cursor: pointer; }
    .monica-ai-messages { flex: 1; overflow-y: auto; padding: 12px 16px; }
    .monica-ai-message { margin-bottom: 10px; padding: 8px 10px; border-radius: 8px; white-space: pre-wrap; }
    .monica-ai-message.user { margin-left: 32px; background: #325776; color: #fff; }
    .monica-ai-message.assistant { margin-right: 32px; background: #f5f5f5; color: #363636; }
    .monica-ai-pending { margin: 0 16px 8px; padding: 10px; border: 1px solid #c5d4e0; background: #eef3f7; border-radius: 8px; }
    .monica-ai-pending ul { margin: 8px 0 12px 18px; }
    .monica-ai-pending .actions { display: flex; justify-content: flex-end; gap: 8px; }
    .monica-ai-error { margin: 0 16px 8px; color: #cc0f35; }
    .monica-ai-form { border-top: 1px solid #ededed; padding: 12px; }
    .monica-ai-form textarea { width: 100%; margin-bottom: 8px; }
    .monica-ai-form button, .monica-ai-pending button { background: #325776; color: #fff; border: 0; border-radius: 4px; padding: 6px 10px; cursor: pointer; }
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
      var configured = root.getAttribute('data-configured') === '1';
      var pendingAction = null;
      var loaded = false;

      function setError(message) {
        errorEl.hidden = !message;
        errorEl.textContent = message || '';
      }

      function render(payload) {
        messagesEl.innerHTML = '';
        (payload.messages || []).forEach(function (message) {
          var item = document.createElement('div');
          item.className = 'monica-ai-message ' + message.role;
          item.textContent = message.body;
          messagesEl.appendChild(item);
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
        draftEl.disabled = !configured || !!pendingAction;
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
          return response.json().then(function (body) {
            if (!response.ok) {
              throw new Error(body.message || 'The assistant could not complete that request.');
            }
            return body;
          });
        });
      }

      function loadHistory() {
        request(root.getAttribute('data-history-url')).then(function (body) {
          loaded = true;
          render(body.data);
        }).catch(function (error) {
          setError(error.message);
        });
      }

      function post(url, payload) {
        request(url, { method: 'POST', body: JSON.stringify(payload) }).then(function (body) {
          render(body.data);
        }).catch(function (error) {
          setError(error.message);
        });
      }

      document.getElementById('monica-ai-toggle').onclick = function () {
        panel.hidden = !panel.hidden;
        if (!panel.hidden && !loaded) loadHistory();
      };
      document.getElementById('monica-ai-close').onclick = function () { panel.hidden = true; };
      document.getElementById('monica-ai-form').onsubmit = function (event) {
        event.preventDefault();
        var message = draftEl.value.trim();
        if (!message || !configured || pendingAction) return;
        draftEl.value = '';
        post(root.getAttribute('data-chat-url'), { message: message });
      };
    })();
  </script>
@endif
