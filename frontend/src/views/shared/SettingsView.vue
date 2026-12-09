<template>
  <div class="max-w-xl card p-6 space-y-5">
    <div>
      <h2 class="text-lg font-bold text-navy-900">Account & Security Settings</h2>
      <p class="text-xs text-slate-500">Update your basic contact information or change your account password.</p>
    </div>

    <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{{ msg }}</div>
    <div v-if="err" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs">{{ err }}</div>

    <form @submit.prevent="save" class="space-y-4">
      <div>
        <label class="label-field">Full Name</label>
        <input v-model="form.name" required class="input-field" />
      </div>
      <div>
        <label class="label-field">Phone Number</label>
        <input v-model="form.phone" class="input-field" />
      </div>
      <div class="pt-3 border-t border-slate-200 space-y-3">
        <div class="text-xs font-bold uppercase text-slate-600">Change Password (Optional)</div>
        <input v-model="form.current_password" type="password" placeholder="Current password" class="input-field" />
        <input v-model="form.new_password" type="password" placeholder="New password (min 8 chars)" class="input-field" />
        <input v-model="form.new_password_confirmation" type="password" placeholder="Confirm new password" class="input-field" />
      </div>
      <button type="submit" :disabled="saving" class="btn-primary w-full">
        {{ saving ? 'Saving...' : 'Save Settings' }}
      </button>
    </form>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const msg = ref('');
const err = ref('');
const saving = ref(false);

const form = reactive({
  name: authStore.user?.name || '',
  phone: authStore.user?.phone || '',
  current_password: '',
  new_password: '',
  new_password_confirmation: '',
});

async function save() {
  saving.value = true;
  msg.value = '';
  err.value = '';
  try {
    const payload = { name: form.name, phone: form.phone };
    if (form.new_password) {
      payload.current_password = form.current_password;
      payload.new_password = form.new_password;
      payload.new_password_confirmation = form.new_password_confirmation;
    }
    const { data } = await api.put('/auth/account', payload);
    authStore.setSession(authStore.token, data.user);
    form.current_password = '';
    form.new_password = '';
    form.new_password_confirmation = '';
    msg.value = data.message;
  } catch (e) {
    err.value = e.response?.data?.message || 'Could not update settings.';
  } finally {
    saving.value = false;
  }
}
</script>
