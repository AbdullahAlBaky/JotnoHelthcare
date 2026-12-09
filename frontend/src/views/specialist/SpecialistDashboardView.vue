<template>
  <div class="space-y-6">
    <!-- KPIs -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Assigned Referrals</div>
        <div class="text-2xl font-bold text-navy-900 mt-1">{{ dash?.stats?.assigned_cases ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Pending Requests</div>
        <div class="text-2xl font-bold text-amber-600 mt-1">{{ dash?.stats?.pending_requests ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Scheduled Consultations</div>
        <div class="text-2xl font-bold text-medical-600 mt-1">{{ dash?.stats?.scheduled_consultations ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Completed Consultations</div>
        <div class="text-2xl font-bold text-tealcare-700 mt-1">{{ dash?.stats?.completed_consultations ?? 0 }}</div>
      </div>
    </div>

    <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ msg }}</div>

    <!-- Specialist Assignments -->
    <div class="card p-5 space-y-4">
      <h3 class="font-bold text-navy-900">Referred Patient Cases</h3>
      <div v-if="!dash?.assignments?.length" class="text-sm text-slate-500 py-4 text-center">No specialist referrals assigned yet.</div>
      <div v-for="a in dash?.assignments || []" :key="a.id" class="p-4 rounded-xl border border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="font-bold text-navy-900">{{ a.patient?.name }}</span>
            <span class="badge bg-medical-50 text-medical-700 capitalize">{{ a.priority }}</span>
            <span class="badge bg-slate-100 text-slate-700 capitalize">{{ a.status }}</span>
          </div>
          <div class="text-xs text-slate-600">Referred by Dr. {{ a.duty_doctor?.name }} · Reason: {{ a.reason }}</div>
          <div v-if="a.prediction" class="text-xs text-medical-700">
            AI Preliminary Category: <strong>{{ a.prediction.predicted_disease }}</strong>
          </div>
        </div>
        <div class="flex flex-wrap gap-2">
          <button v-if="a.status === 'assigned'" @click="updateAssignment(a.id, 'accepted')" class="btn-teal text-xs py-1.5 px-3">Accept Case</button>
          <button v-if="a.status !== 'completed'" @click="updateAssignment(a.id, 'completed')" class="btn-secondary text-xs py-1.5 px-3">Complete</button>
          <router-link :to="`/doctor/patients/${a.patient_id}`" class="btn-primary text-xs py-1.5 px-3">Open Full Chart</router-link>
        </div>
      </div>
    </div>

    <!-- Consultation Requests & Schedule -->
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Consultation Requests</h3>
        <div v-if="!dash?.consultation_requests?.length" class="text-sm text-slate-500">No consultation requests.</div>
        <div v-for="cr in dash?.consultation_requests || []" :key="cr.id" class="p-3.5 rounded-xl border border-slate-200 space-y-2 text-xs">
          <div class="flex justify-between">
            <strong class="text-sm text-navy-900">{{ cr.patient?.name }}</strong>
            <span class="badge bg-amber-100 text-amber-800 capitalize">{{ cr.status }}</span>
          </div>
          <p class="text-slate-600">{{ cr.reason }}</p>
          <div v-if="cr.status === 'pending'" class="flex gap-2">
            <button @click="respondReq(cr.id, 'scheduled')" class="btn-teal text-xs py-1 px-3">Accept & Schedule</button>
            <button @click="respondReq(cr.id, 'declined')" class="btn-secondary text-xs py-1 px-3">Decline</button>
          </div>
        </div>
      </div>

      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">My Video Consultations</h3>
        <div v-if="!dash?.consultations?.length" class="text-sm text-slate-500">No consultations scheduled.</div>
        <div v-for="c in dash?.consultations || []" :key="c.id" class="p-3.5 rounded-xl border border-slate-200 flex items-center justify-between gap-2 text-xs">
          <div>
            <div class="font-bold text-navy-900 text-sm">{{ c.patient?.name }}</div>
            <div class="text-slate-500">{{ new Date(c.scheduled_at).toLocaleString() }} · <span class="capitalize">{{ c.status.replace('_', ' ') }}</span></div>
          </div>
          <router-link :to="`/consultations/${c.id}`" class="btn-primary text-xs py-1.5 px-3">Open Room</router-link>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../services/api';

const dash = ref(null);
const msg = ref('');

async function load() {
  const { data } = await api.get('/specialist/dashboard');
  dash.value = data;
}

onMounted(load);

async function updateAssignment(id, status) {
  await api.patch(`/specialist-assignments/${id}`, { status });
  msg.value = `Referral status updated to ${status}.`;
  await load();
}

async function respondReq(id, status) {
  await api.patch(`/consultation-requests/${id}`, { status });
  msg.value = `Consultation request ${status}.`;
  await load();
}
</script>
