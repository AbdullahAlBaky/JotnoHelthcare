<template>
  <div class="space-y-6">
    <!-- Request Consultation Form (Patients & Duty Doctors) -->
    <div v-if="['patient', 'duty_doctor'].includes(authStore.user?.role)" class="card p-6 space-y-4">
      <h2 class="text-lg font-bold text-navy-900">Request a Video Consultation</h2>
      <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{{ msg }}</div>
      <form @submit.prevent="submitRequest" class="grid sm:grid-cols-12 gap-3">
        <select v-model="reqForm.consultation_type" class="input-field sm:col-span-3 text-sm">
          <option value="duty_doctor">Duty Doctor Consultation</option>
          <option value="specialist">Specialist Consultation</option>
        </select>
        <input v-model="reqForm.preferred_time" type="datetime-local" class="input-field sm:col-span-3 text-sm" />
        <input v-model="reqForm.reason" required placeholder="Reason for consultation..." class="input-field sm:col-span-4 text-sm" />
        <button type="submit" class="btn-primary sm:col-span-2 text-sm">Request</button>
      </form>
    </div>

    <!-- Scheduled & Past Consultations -->
    <div class="card p-6 space-y-4">
      <h3 class="text-lg font-bold text-navy-900">Video Consultations</h3>
      <div v-if="!consultations.length" class="text-sm text-slate-500 py-6 text-center">No video consultations scheduled yet.</div>
      <div class="grid md:grid-cols-2 gap-4">
        <div v-for="c in consultations" :key="c.id" class="p-4 rounded-xl border border-slate-200 space-y-3">
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="font-bold text-navy-900">
                {{ authStore.user?.role === 'patient' ? `Dr. ${c.doctor?.name}` : c.patient?.name }}
              </div>
              <div class="text-xs text-slate-500">
                {{ c.department?.name || 'General Medicine' }} · Room: <span class="font-mono">{{ c.room_code }}</span>
              </div>
            </div>
            <span class="badge capitalize" :class="c.status === 'completed' ? 'bg-emerald-100 text-emerald-800' : c.status === 'in_progress' ? 'bg-medical-100 text-medical-800' : 'bg-amber-100 text-amber-800'">
              {{ c.status.replace('_', ' ') }}
            </span>
          </div>
          <div class="text-xs text-slate-600">Scheduled: {{ new Date(c.scheduled_at).toLocaleString() }}</div>
          <div v-if="c.follow_up_recommendations" class="p-2.5 rounded bg-tealcare-50 border border-tealcare-200 text-xs text-tealcare-900">
            <strong>Follow-up:</strong> {{ c.follow_up_recommendations }}
          </div>
          <div class="flex justify-end">
            <router-link :to="`/consultations/${c.id}`" class="btn-primary text-xs py-1.5 px-3.5">
              {{ c.status === 'completed' ? 'View Summary' : 'Enter Video Room →' }}
            </router-link>
          </div>
        </div>
      </div>
    </div>

    <!-- Pending Requests History -->
    <div v-if="requests.length" class="card p-6 space-y-3">
      <h3 class="font-bold text-navy-900">Consultation Requests</h3>
      <div v-for="r in requests" :key="r.id" class="p-3 rounded-lg border border-slate-200 flex items-center justify-between text-xs">
        <div>
          <strong class="text-navy-900 capitalize">{{ r.consultation_type.replace('_', ' ') }}</strong> — {{ r.reason }}
          <div class="text-slate-400">Requested: {{ new Date(r.created_at).toLocaleString() }}</div>
        </div>
        <span class="badge bg-slate-100 text-slate-700 capitalize">{{ r.status }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const consultations = ref([]);
const requests = ref([]);
const msg = ref('');
const reqForm = reactive({ consultation_type: 'duty_doctor', preferred_time: '', reason: '' });

async function load() {
  const [cRes, rRes] = await Promise.all([api.get('/consultations'), api.get('/consultation-requests')]);
  consultations.value = cRes.data.consultations || [];
  requests.value = rRes.data.requests || [];
}

onMounted(load);

async function submitRequest() {
  await api.post('/consultation-requests', reqForm);
  reqForm.reason = '';
  msg.value = 'Consultation request submitted to doctor.';
  await load();
}
</script>
