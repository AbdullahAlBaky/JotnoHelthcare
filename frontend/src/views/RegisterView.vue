<template>
  <div class="min-h-screen bg-[#f4f7fa] flex items-center justify-center p-4">
    <div class="w-full max-w-2xl card p-7 sm:p-9 shadow-lg">
      <div class="flex items-center justify-between mb-6">
        <div>
          <router-link to="/" class="text-sm font-bold text-medical-600">← JotnoHealthcare</router-link>
          <h1 class="text-2xl font-bold text-navy-900 mt-1">Create an Account</h1>
          <p class="text-sm text-slate-500">Join the doctor-supervised virtual healthcare platform.</p>
        </div>
      </div>

      <div v-if="error" class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
        {{ error }}
      </div>

      <form @submit.prevent="submitRegister" class="space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="label-field">Full Name</label>
            <input v-model="form.name" type="text" required class="input-field" placeholder="e.g. Tariqul Islam" />
          </div>
          <div>
            <label class="label-field">Account Role</label>
            <select v-model="form.role" class="input-field">
              <option value="patient">Patient</option>
              <option value="caregiver">Caregiver</option>
              <option value="duty_doctor">Duty Doctor (Requires Admin Verification)</option>
              <option value="specialist_doctor">Specialist Doctor (Requires Admin Verification)</option>
            </select>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="label-field">Email Address</label>
            <input v-model="form.email" type="email" required class="input-field" placeholder="name@example.com" />
          </div>
          <div>
            <label class="label-field">Phone Number</label>
            <input v-model="form.phone" type="text" class="input-field" placeholder="+880-17..." />
          </div>
        </div>

        <!-- Patient specific fields -->
        <div v-if="form.role === 'patient'" class="grid sm:grid-cols-3 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
          <div>
            <label class="label-field">Date of Birth</label>
            <input v-model="form.date_of_birth" type="date" class="input-field" />
          </div>
          <div>
            <label class="label-field">Age</label>
            <input v-model.number="form.age" type="number" min="0" max="125" class="input-field" placeholder="Years" />
          </div>
          <div>
            <label class="label-field">Gender</label>
            <select v-model="form.gender" class="input-field">
              <option value="">Select</option>
              <option value="Female">Female</option>
              <option value="Male">Male</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>

        <!-- Doctor specific fields -->
        <div v-if="form.role === 'duty_doctor' || form.role === 'specialist_doctor'" class="grid sm:grid-cols-2 gap-4 p-4 rounded-xl bg-medical-50/50 border border-medical-100">
          <div>
            <label class="label-field">Medical Department</label>
            <select v-model="form.department_id" class="input-field">
              <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div>
            <label class="label-field">Medical License Number</label>
            <input v-model="form.license_number" type="text" class="input-field" placeholder="e.g. BMDC-A-55102" />
          </div>
          <div>
            <label class="label-field">Qualification</label>
            <input v-model="form.qualification" type="text" class="input-field" placeholder="MBBS, FCPS..." />
          </div>
          <div>
            <label class="label-field">Specialization</label>
            <input v-model="form.specialization" type="text" class="input-field" placeholder="Internal Medicine / Cardiology" />
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="label-field">Password (min 8 chars)</label>
            <input v-model="form.password" type="password" required minlength="8" class="input-field" />
          </div>
          <div>
            <label class="label-field">Confirm Password</label>
            <input v-model="form.password_confirmation" type="password" required minlength="8" class="input-field" />
          </div>
        </div>

        <button type="submit" :disabled="loading" class="btn-primary w-full py-3">
          {{ loading ? 'Creating account...' : 'Create Account' }}
        </button>
      </form>

      <p class="text-sm text-slate-600 mt-5 text-center">
        Already have an account?
        <router-link to="/login" class="text-medical-600 font-semibold hover:underline">Sign in</router-link>
      </p>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../services/api';
import { authStore } from '../stores/auth';

const router = useRouter();
const departments = ref([]);
const loading = ref(false);
const error = ref('');

const form = reactive({
  name: '',
  email: '',
  phone: '',
  role: 'patient',
  date_of_birth: '',
  age: null,
  gender: '',
  department_id: null,
  license_number: '',
  qualification: '',
  specialization: '',
  password: '',
  password_confirmation: '',
});

onMounted(async () => {
  try {
    const { data } = await api.get('/departments');
    departments.value = data.departments || [];
    if (departments.value.length) form.department_id = departments.value[0].id;
  } catch {
    // ignore
  }
});

async function submitRegister() {
  loading.value = true;
  error.value = '';
  try {
    const { data } = await api.post('/auth/register', form);
    authStore.setSession(data.token, data.user);
    router.push(authStore.homePathForRole(data.user.role));
  } catch (err) {
    const errs = err.response?.data?.errors;
    if (errs) {
      error.value = Object.values(errs).flat().join(' ');
    } else {
      error.value = err.response?.data?.message || 'Registration failed.';
    }
  } finally {
    loading.value = false;
  }
}
</script>
