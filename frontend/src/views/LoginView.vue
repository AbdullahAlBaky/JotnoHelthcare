<template>
  <div class="min-h-screen bg-[#f4f7fa] flex items-center justify-center p-4">
    <div class="w-full max-w-4xl grid md:grid-cols-12 card overflow-hidden shadow-lg">
      <!-- Left info & demo quick-fill -->
      <div class="md:col-span-5 bg-navy-900 text-white p-7 flex flex-col justify-between">
        <div>
          <router-link to="/" class="inline-flex items-center gap-2 mb-6">
            <div class="w-8 h-8 rounded-lg bg-tealcare-600 flex items-center justify-center font-bold">J</div>
            <span class="font-bold text-lg">JotnoHealthcare</span>
          </router-link>
          <h2 class="text-xl font-bold mb-2">Welcome Back</h2>
          <p class="text-xs text-slate-300 leading-relaxed mb-6">
            Sign in to access your role-specific healthcare dashboard. Click any demo role below to populate credentials for testing.
          </p>

          <div class="space-y-2">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-tealcare-100">Demo Accounts (Click to Fill)</div>
            <button
              v-for="d in demoAccounts"
              :key="d.email"
              type="button"
              @click="fillDemo(d)"
              class="w-full text-left px-3 py-2 rounded-lg bg-white/10 hover:bg-white/20 transition text-xs flex items-center justify-between"
            >
              <div>
                <div class="font-semibold text-white">{{ d.label }}</div>
                <div class="text-[11px] text-slate-300">{{ d.email }}</div>
              </div>
              <span class="text-tealcare-100 text-[11px] font-medium">Use →</span>
            </button>
          </div>
        </div>
        <p class="text-[11px] text-slate-400 mt-6">
          100% Local Stack: Vue 3 + Laravel + SQLite + Flask ML
        </p>
      </div>

      <!-- Right login form -->
      <div class="md:col-span-7 p-7 sm:p-9 bg-white">
        <h1 class="text-2xl font-bold text-navy-900 mb-1">Sign In</h1>
        <p class="text-sm text-slate-500 mb-6">Enter your JotnoHealthcare account credentials.</p>

        <div v-if="error" class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
          {{ error }}
        </div>
        <div v-if="successMsg" class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
          {{ successMsg }}
        </div>

        <form @submit.prevent="submitLogin" class="space-y-4">
          <div>
            <label class="label-field">Email Address</label>
            <input v-model="form.email" type="email" required class="input-field" placeholder="you@jotnohealthcare.local" />
          </div>
          <div>
            <div class="flex items-center justify-between">
              <label class="label-field">Password</label>
              <button type="button" @click="showReset = !showReset" class="text-xs text-medical-600 hover:underline font-medium">
                Forgot password?
              </button>
            </div>
            <input v-model="form.password" type="password" required class="input-field" placeholder="••••••••" />
          </div>
          <button type="submit" :disabled="loading" class="btn-primary w-full py-3">
            {{ loading ? 'Signing in...' : 'Sign In' }}
          </button>
        </form>

        <!-- Local Password Reset Flow -->
        <div v-if="showReset" class="mt-6 p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-bold text-navy-900">Local Password Reset</h3>
            <button type="button" @click="showReset = false" class="text-xs text-slate-500">Close</button>
          </div>
          <p class="text-xs text-slate-600">
            Generate a local 6-digit reset code without external email services.
          </p>
          <div class="flex gap-2">
            <input v-model="resetForm.email" type="email" placeholder="Account email" class="input-field" />
            <button type="button" @click="requestResetCode" class="btn-secondary shrink-0">Get Code</button>
          </div>
          <div v-if="generatedCode" class="p-2.5 rounded-lg bg-medical-50 border border-medical-200 text-xs text-medical-800">
            Local Reset Code (valid 15 min): <strong class="font-mono text-sm">{{ generatedCode }}</strong>
          </div>
          <div v-if="generatedCode" class="space-y-2 pt-1">
            <input v-model="resetForm.reset_code" type="text" placeholder="6-digit code" class="input-field" />
            <input v-model="resetForm.password" type="password" placeholder="New password (min 8 chars)" class="input-field" />
            <input v-model="resetForm.password_confirmation" type="password" placeholder="Confirm new password" class="input-field" />
            <button type="button" @click="confirmReset" class="btn-teal w-full">Reset Password</button>
          </div>
        </div>

        <p class="text-sm text-slate-600 mt-6 text-center">
          Don't have an account?
          <router-link to="/register" class="text-medical-600 font-semibold hover:underline">Register here</router-link>
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../services/api';
import { authStore } from '../stores/auth';

const router = useRouter();
const form = reactive({ email: '', password: '' });
const loading = ref(false);
const error = ref('');
const successMsg = ref('');

const showReset = ref(false);
const generatedCode = ref('');
const resetForm = reactive({ email: '', reset_code: '', password: '', password_confirmation: '' });

const demoAccounts = [
  { label: 'Patient — Amina Chowdhury', email: 'patient@jotnohealthcare.local', pass: 'Patient@1234' },
  { label: 'Duty Doctor — Dr. Farhana Rahman', email: 'duty.doctor@jotnohealthcare.local', pass: 'Doctor@1234' },
  { label: 'Specialist — Dr. Mahmudul Karim', email: 'specialist.cardio@jotnohealthcare.local', pass: 'Specialist@1234' },
  { label: 'Caregiver — Sadia Chowdhury', email: 'caregiver@jotnohealthcare.local', pass: 'Caregiver@1234' },
  { label: 'Administrator — System Admin', email: 'admin@jotnohealthcare.local', pass: 'Admin@1234' },
];

function fillDemo(d) {
  form.email = d.email;
  form.password = d.pass;
  error.value = '';
}

async function submitLogin() {
  loading.value = true;
  error.value = '';
  try {
    const { data } = await api.post('/auth/login', form);
    authStore.setSession(data.token, data.user);
    router.push(authStore.homePathForRole(data.user.role));
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to sign in. Please check your credentials.';
  } finally {
    loading.value = false;
  }
}

async function requestResetCode() {
  error.value = '';
  successMsg.value = '';
  try {
    const { data } = await api.post('/auth/password-reset/request', { email: resetForm.email });
    generatedCode.value = data.reset_code;
    resetForm.reset_code = data.reset_code;
  } catch (err) {
    error.value = err.response?.data?.message || 'Could not generate reset code.';
  }
}

async function confirmReset() {
  error.value = '';
  try {
    const { data } = await api.post('/auth/password-reset/confirm', resetForm);
    successMsg.value = data.message;
    showReset.value = false;
    generatedCode.value = '';
    form.email = resetForm.email;
  } catch (err) {
    error.value = err.response?.data?.message || 'Password reset failed.';
  }
}
</script>
