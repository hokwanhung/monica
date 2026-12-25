<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Sparkles, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import emitter from 'tiny-emitter/instance';

const props = defineProps({
  vaultId: {
    type: String,
    default: null,
  },
  configured: {
    type: Boolean,
    default: false,
  },
});

const open = ref(false);
const loading = ref(false);
const draft = ref('');
const error = ref('');
const messages = ref([]);
const pendingAction = ref(null);
const scroller = ref(null);

const greeting = computed(() => trans('What can I help you today, administrator?'));

const scrollToBottom = async () => {
  await nextTick();
  if (scroller.value) {
    scroller.value.scrollTop = scroller.value.scrollHeight;
  }
};

const applyPayload = (payload) => {
  messages.value = payload.messages ?? [];
  pendingAction.value = payload.pending_action ?? null;
  scrollToBottom();
};

const loadHistory = () => {
  loading.value = true;
  error.value = '';
  axios
    .get(route('settings.ai.history'))
    .then((response) => {
      applyPayload(response.data.data);
    })
    .catch((err) => {
      error.value = err.response?.data?.message ?? trans('The assistant could not load the conversation.');
    })
    .finally(() => {
      loading.value = false;
    });
};

const toggle = () => {
  open.value = !open.value;
  if (open.value && messages.value.length === 0) {
    loadHistory();
  }
};

onMounted(() => {
  emitter.on('monica-ai-toggle', toggle);
});

onUnmounted(() => {
  emitter.off('monica-ai-toggle', toggle);
});

const send = () => {
  const message = draft.value.trim();
  if (!message || loading.value || !props.configured) {
    return;
  }

  loading.value = true;
  error.value = '';
  axios
    .post(route('settings.ai.chat'), {
      message,
      vault_id: props.vaultId,
    })
    .then((response) => {
      draft.value = '';
      applyPayload(response.data.data);
    })
    .catch((err) => {
      error.value = err.response?.data?.message ?? trans('The assistant could not answer.');
    })
    .finally(() => {
      loading.value = false;
    });
};

const confirmPlan = () => {
  if (!pendingAction.value || loading.value) {
    return;
  }

  loading.value = true;
  error.value = '';
  axios
    .post(route('settings.ai.confirm'), {
      pending_action_id: pendingAction.value.id,
    })
    .then((response) => {
      applyPayload(response.data.data);
    })
    .catch((err) => {
      error.value = err.response?.data?.message ?? trans('The assistant could not save those changes.');
    })
    .finally(() => {
      loading.value = false;
    });
};

const cancelPlan = () => {
  if (!pendingAction.value || loading.value) {
    return;
  }

  loading.value = true;
  error.value = '';
  axios
    .post(route('settings.ai.cancel'), {
      pending_action_id: pendingAction.value.id,
    })
    .then((response) => {
      applyPayload(response.data.data);
    })
    .catch((err) => {
      error.value = err.response?.data?.message ?? trans('The assistant could not cancel those changes.');
    })
    .finally(() => {
      loading.value = false;
    });
};

watch(open, (value) => {
  if (value) {
    scrollToBottom();
  }
});
</script>

<template>
  <div>
    <button
      type="button"
      class="fixed bottom-6 end-6 z-40 flex h-12 w-12 items-center justify-center rounded-full bg-sky-600 text-white shadow-lg hover:bg-sky-700"
      :aria-label="$t('AI assistant')"
      @click="toggle">
      <Sparkles class="h-5 w-5" />
    </button>

    <div
      v-if="open"
      class="fixed bottom-20 end-6 z-40 flex h-[32rem] w-[22rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900">
      <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700">
        <div class="flex items-center gap-2 text-sm font-medium dark:text-slate-100">
          <Sparkles class="h-4 w-4 text-sky-600" />
          {{ $t('AI assistant') }}
        </div>
        <button type="button" class="text-gray-500 hover:text-gray-800 dark:hover:text-gray-200" @click="open = false">
          <X class="h-4 w-4" />
        </button>
      </div>

      <div ref="scroller" class="flex-1 space-y-3 overflow-y-auto px-4 py-3 text-sm">
        <p v-if="!configured" class="rounded-md bg-amber-50 p-3 text-amber-900 dark:bg-amber-950 dark:text-amber-100">
          {{ $t('The assistant is not configured.') }}
        </p>

        <div
          v-for="message in messages"
          :key="message.id"
          class="rounded-lg px-3 py-2"
          :class="
            message.role === 'user'
              ? 'ms-8 bg-sky-600 text-white'
              : 'me-8 bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-slate-100'
          ">
          {{ message.body }}
        </div>

        <p v-if="messages.length === 0 && configured" class="text-gray-500">
          {{ greeting }}
        </p>

        <div
          v-if="pendingAction"
          class="rounded-lg border border-sky-200 bg-sky-50 p-3 dark:border-sky-800 dark:bg-sky-950">
          <p class="mb-2 font-medium text-sky-900 dark:text-sky-100">
            {{ $t('Please confirm these changes') }}
          </p>
          <ul class="mb-3 list-disc space-y-1 ps-5 text-sky-900 dark:text-sky-100">
            <li v-for="(summary, index) in pendingAction.summaries" :key="index">
              {{ summary }}
            </li>
          </ul>
          <div class="flex justify-end gap-2">
            <button
              type="button"
              class="rounded-md border border-gray-300 px-3 py-1 text-sm dark:border-gray-600"
              :disabled="loading"
              @click="cancelPlan">
              {{ $t('Cancel') }}
            </button>
            <button
              type="button"
              class="rounded-md bg-sky-600 px-3 py-1 text-sm text-white"
              :disabled="loading"
              @click="confirmPlan">
              {{ $t('Confirm') }}
            </button>
          </div>
        </div>

        <p v-if="error" class="text-red-600">{{ error }}</p>
      </div>

      <form class="border-t border-gray-200 p-3 dark:border-gray-700" @submit.prevent="send">
        <textarea
          v-model="draft"
          rows="3"
          class="mb-2 w-full rounded-md border border-gray-300 px-2 py-1 text-sm dark:border-gray-700 dark:bg-slate-900 dark:text-slate-100"
          :placeholder="$t('Write a paragraph or a question')"
          :disabled="loading || !configured || !!pendingAction" />
        <div class="flex justify-end">
          <button
            type="submit"
            class="rounded-md bg-sky-600 px-3 py-1 text-sm text-white disabled:opacity-50"
            :disabled="loading || !configured || !!pendingAction || draft.trim() === ''">
            {{ $t('Send') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
