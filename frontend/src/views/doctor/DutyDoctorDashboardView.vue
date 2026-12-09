<template>
  <div class="space-y-6">
    <!-- KPI Row -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Assigned Patients</div>
        <div class="text-2xl font-bold text-navy-900 mt-1">{{ dash?.stats?.assigned_patients ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Pending Admissions</div>
        <div class="text-2xl font-bold text-amber-600 mt-1">{{ dash?.stats?.pending_admissions ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">AI Predictions to Review</div>
        <div class="text-2xl font-bold text-medical-600 mt-1">{{ dash?.stats?.pending_predictions ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Urgent Clinical Alerts</div>
        <div class="text-2xl font-bold text-rose-600 mt-1">{{ dash?.stats?.urgent_alerts ?? 0 }}</div>
      </div>
    </div>

    <div v-if="notice" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ notice }}</div>

    <!-- Pending Admissions & Priority AI Review Queue -->
    <div class="grid lg:grid-cols-12 gap-6">
      <!-- Pending Virtual Admissions -->
      <div class="lg:col-span-6 card p-5 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="font-bold text-navy-900">Incoming Virtual Admissions</h3>
          <span class="badge bg-amber-100 text-amber-800">{{ dash?.pending_admissions?.length || 0 }} waiting</span>
        </div>
        <div v-if="!dash?.pending_admissions?.length" class="text-sm text-slate-500 py-4 text-center">No pending admissions.</div>
        <div v-for="adm in dash?.pending_admissions || []" :key="adm.id" class="p-4 rounded-xl border border-slate-200 space-y-2.5">
          <div class="flex items-center justify-between gap-2">
            <div>
              <span class="font-bold text-navy-900 text-sm">{{ adm.patient?.name }}</span>
              <span class="text-xs text-slate-500 ml-2">({{ adm.patient?.patient_profile?.age || '?' }} yrs)</span>
            </div>
            <div class="flex gap-1.5 flex-wrap">
              <span class="badge capitalize" :class="adm.priority === 'urgent' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'">
                {{ adm.priority }} · {{ adm.status.replace('_', ' ') }}
              </span>
              <span
                class="badge capitalize"
                :class="adm.payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : adm.payment_status === 'pending_verification' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800'"
              >
                {{ adm.payment_status === 'paid' ? `Paid (${(adm.latest_payment?.payment_method || '').toUpperCase()})` : (adm.payment_status || 'unpaid').replace('_', ' ') }}
              </span>
            </div>
          </div>
          <p class="text-xs text-slate-700"><strong>Complaint:</strong> {{ adm.chief_complaint }}</p>
          <div class="flex flex-wrap gap-2 pt-1">
            <button @click="reviewAdmission(adm.id, 'admitted')" class="btn-teal text-xs py-1.5 px-3">Admit to Home Care</button>
            <button @click="reviewAdmission(adm.id, 'under_review')" class="btn-secondary text-xs py-1.5 px-3">Mark Under Review</button>
            <router-link :to="`/doctor/patients/${adm.patient_id}`" class="btn-primary text-xs py-1.5 px-3 ml-auto">Open Chart</router-link>
          </div>
        </div>
      </div>

      <!-- Priority Attention Queue: Pending AI Predictions + Vital Alerts -->
      <div class="lg:col-span-6 card p-5 space-y-4">
        <h3 class="font-bold text-navy-900">Priority Attention Queue (AI & Vital Alerts)</h3>

        <div v-if="dash?.alert_observations?.length" class="space-y-2">
          <div class="text-xs font-bold uppercase text-rose-700">Unverified High/Critical Vitals</div>
          <div v-for="o in dash.alert_observations" :key="o.id" class="p-3 rounded-lg bg-rose-50 border border-rose-200 flex items-center justify-between gap-2 text-xs">
            <div>
              <strong class="text-navy-900">{{ o.patient?.name }}</strong> —
              <span class="capitalize">{{ o.observation_type.replace('_', ' ') }}</span>:
              <strong class="text-rose-800">{{ o.value }} {{ o.unit }}</strong>
            </div>
            <router-link :to="`/doctor/patients/${o.patient_id}`" class="text-medical-700 font-semibold hover:underline">Review →</router-link>
          </div>
        </div>

        <div class="space-y-2">
          <div class="text-xs font-bold uppercase text-medical-700">Preliminary AI Predictions Awaiting Physician Review</div>
          <div v-if="!dash?.pending_predictions?.length" class="text-xs text-slate-500">No pending AI predictions.</div>
          <div v-for="p in dash?.pending_predictions || []" :key="p.id" class="p-3.5 rounded-xl border border-slate-200 flex items-center justify-between gap-3">
            <div>
              <div class="flex items-center gap-2 flex-wrap">
                <strong class="text-sm text-navy-900">{{ p.patient?.name }}</strong>
                <span class="badge bg-medical-50 text-medical-700">{{ p.predicted_disease }} ({{ Math.round(p.confidence_score * 100) }}%)</span>
                <span v-if="p.emergency_flag" class="badge bg-rose-100 text-rose-800">Urgent Flag</span>
              </div>
              <div class="text-xs text-slate-500 mt-1">
                Symptoms: {{ (p.submission?.selected_symptoms || []).slice(0, 4).join(', ').replace(/_/g, ' ') }}
              </div>
            </div>
            <router-link :to="`/doctor/patients/${p.patient_id}`" class="btn-primary text-xs py-1.5 px-3 shrink-0">Review</router-link>
          </div>
        </div>
      </div>
    </div>

    <!-- Pending Consultation Requests -->
    <div v-if="dash?.consultation_requests?.length" class="card p-5 space-y-3">
      <h3 class="font-bold text-navy-900">Pending Consultation Requests</h3>
      <div class="grid md:grid-cols-2 gap-3">
        <div v-for="cr in dash.consultation_requests" :key="cr.id" class="p-3.5 rounded-xl border border-slate-200 flex items-center justify-between gap-3">
          <div class="text-xs">
            <div class="font-bold text-navy-900 text-sm">{{ cr.patient?.name }}</div>
            <div class="text-slate-600 mt-0.5">{{ cr.reason }}</div>
          </div>
          <div class="flex gap-1.5 shrink-0">
            <button @click="acceptConsultation(cr.id)" class="btn-teal text-xs py-1.5 px-3">Accept & Schedule</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Assigned Patients Table -->
    <div class="card p-5 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="font-bold text-navy-900">Assigned Patients Directory</h3>
        <input v-model="search" placeholder="Filter patients by name..." class="input-field w-60 py-1.5 text-xs" />
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs sm:text-sm">
          <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
            <tr>
              <th class="px-3 py-2.5">Patient</th>
              <th class="px-3 py-2.5">Age / Gender</th>
              <th class="px-3 py-2.5">Latest Admission</th>
              <th class="px-3 py-2.5">Latest AI Assessment</th>
              <th class="px-3 py-2.5 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="p in filteredPatients" :key="p.id">
              <td class="px-3 py-3">
                <div class="font-semibold text-navy-900">{{ p.name }}</div>
                <div class="text-xs text-slate-500">{{ p.email }}</div>
              </td>
              <td class="px-3 py-3 text-slate-600">
                {{ p.profile?.age ?? '—' }} yrs · {{ p.profile?.gender || '—' }}
              </td>
              <td class="px-3 py-3">
                <span v-if="p.latest_admission" class="badge bg-slate-100 text-slate-700 capitalize">
                  {{ p.latest_admission.status.replace('_', ' ') }}
                </span>
                <span v-else class="text-slate-400 text-xs">None</span>
              </td>
              <td class="px-3 py-3">
                <div v-if="p.latest_prediction" class="text-xs">
                  <span class="font-semibold text-navy-900">{{ p.latest_prediction.predicted_disease }}</span>
                  <span class="ml-1 badge" :class="p.latest_prediction.review_status === 'reviewed' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                    {{ p.latest_prediction.review_status.replace('_', ' ') }}
                  </span>
                </div>
                <span v-else class="text-slate-400 text-xs">No assessments</span>
              </td>
              <td class="px-3 py-3 text-right">
                <router-link :to="`/doctor/patients/${p.id}`" class="btn-primary text-xs py-1.5 px-3">
                  Open Clinical Chart
                </router-link>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../services/api';

const dash = ref(null);
const search = ref('');
const notice = ref('');

async function load() {
  const { data } = await api.get('/doctor/dashboard');
  dash.value = data;
}

onMounted(load);

const filteredPatients = computed(() => {
  const q = search.value.trim().toLowerCase();
  return (dash.value?.patients || []).filter((p) => !q || p.name.toLowerCase().includes(q) || p.email.toLowerCase().includes(q));
});

async function reviewAdmission(id, status) {
  await api.patch(`/admissions/${id}/review`, {
    status,
    review_notes: status === 'admitted' ? 'Accepted for supervised virtual home care.' : 'Under clinical review by duty doctor.',
  });
  notice.value = `Admission #${id} updated to ${status.replace('_', ' ')}.`;
  await load();
}

async function acceptConsultation(reqId) {
  await api.patch(`/consultation-requests/${reqId}`, { status: 'scheduled' });
  notice.value = 'Video consultation scheduled and patient notified.';
  await load();
}
</script>
