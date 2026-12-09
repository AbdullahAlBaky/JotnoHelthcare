<template>
  <div class="space-y-6">
    <div class="card p-5 bg-gradient-to-r from-navy-900 to-tealcare-700 text-white">
      <div class="text-xs uppercase tracking-wider text-tealcare-100 font-semibold">Consent-Authorized Caregiver Portal</div>
      <h2 class="text-2xl font-bold mt-0.5">Welcome, {{ dash?.caregiver?.name }}</h2>
      <p class="text-xs text-slate-200 mt-1">
        You currently have explicit patient consent to monitor <strong>{{ dash?.authorized_patient_count || 0 }}</strong> linked patient(s).
      </p>
    </div>

    <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ msg }}</div>

    <div v-if="!dash?.linked_patients?.length" class="card p-10 text-center text-sm text-slate-500">
      No patients have authorized your caregiver account yet. Ask the patient to authorize your email from their Profile → Authorized Caregivers panel.
    </div>

    <div v-for="item in dash?.linked_patients || []" :key="item.patient.id" class="card p-6 space-y-5">
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-2 pb-4 border-b border-slate-200">
        <div>
          <h3 class="text-lg font-bold text-navy-900">{{ item.patient.name }}</h3>
          <div class="text-xs text-slate-500">
            Relationship: <strong>{{ item.relationship }}</strong> · Duty Doctor: <strong>{{ item.profile?.assigned_duty_doctor?.name || 'Pending' }}</strong>
          </div>
        </div>
        <span class="badge bg-emerald-100 text-emerald-800">Consent Verified</span>
      </div>

      <div class="grid lg:grid-cols-12 gap-5">
        <!-- Log Vital Reading on Behalf of Patient -->
        <div class="lg:col-span-4 p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
          <h4 class="font-bold text-sm text-navy-900">Log Home Vital Measurement</h4>
          <form @submit.prevent="logVital(item.patient.id)" class="space-y-2.5">
            <select v-model="vitalForm.observation_type" @change="syncUnit" class="input-field text-xs">
              <option value="temperature">Temperature (°C)</option>
              <option value="blood_pressure">Blood Pressure (mmHg)</option>
              <option value="heart_rate">Heart Rate (bpm)</option>
              <option value="oxygen_saturation">SpO2 (%)</option>
              <option value="blood_glucose">Blood Glucose (mg/dL)</option>
            </select>
            <div class="grid grid-cols-2 gap-2">
              <input v-model="vitalForm.value" required placeholder="Value" class="input-field text-xs" />
              <input v-model="vitalForm.unit" required class="input-field text-xs" />
            </div>
            <input v-model="vitalForm.notes" placeholder="Caregiver note..." class="input-field text-xs" />
            <button type="submit" class="btn-teal w-full text-xs">Record Observation</button>
          </form>
        </div>

        <!-- Doctor-Approved Care Plans -->
        <div class="lg:col-span-4 space-y-2">
          <h4 class="font-bold text-sm text-navy-900">Doctor-Approved Care Instructions</h4>
          <div v-if="!item.care_plans?.length" class="text-xs text-slate-500">No active care plans shared.</div>
          <div v-for="cp in item.care_plans" :key="cp.id" class="p-3 rounded-lg border border-tealcare-200 bg-tealcare-50/60 text-xs space-y-1">
            <div class="font-bold text-navy-900">{{ cp.title }}</div>
            <p class="text-slate-700 whitespace-pre-line">{{ cp.instructions }}</p>
            <div class="text-[11px] text-slate-500">By Dr. {{ cp.doctor?.name }}</div>
          </div>
        </div>

        <!-- Recent Vitals & Reminders -->
        <div class="lg:col-span-4 space-y-3">
          <div>
            <h4 class="font-bold text-sm text-navy-900 mb-2">Recent Observations</h4>
            <div v-for="o in item.latest_observations" :key="o.id" class="text-xs py-1.5 border-b border-slate-100 flex justify-between">
              <span class="capitalize text-slate-700">{{ o.observation_type.replace('_', ' ') }}</span>
              <strong class="text-navy-900">{{ o.value }} {{ o.unit }}</strong>
            </div>
          </div>
          <div>
            <h4 class="font-bold text-sm text-navy-900 mb-2">Upcoming Reminders</h4>
            <div v-if="!item.reminders?.length" class="text-xs text-slate-500">No pending reminders.</div>
            <div v-for="r in item.reminders" :key="r.id" class="p-2 rounded bg-amber-50 border border-amber-200 text-xs mb-1.5">
              <div class="font-semibold text-navy-900">{{ r.title }}</div>
              <div class="text-[11px] text-slate-500">Due: {{ new Date(r.due_at).toLocaleString() }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../services/api';

const dash = ref(null);
const msg = ref('');
const unitMap = { temperature: '°C', blood_pressure: 'mmHg', heart_rate: 'bpm', oxygen_saturation: '%', blood_glucose: 'mg/dL' };
const vitalForm = reactive({ observation_type: 'temperature', value: '', unit: '°C', notes: '' });

function syncUnit() {
  vitalForm.unit = unitMap[vitalForm.observation_type] || '';
}

async function load() {
  const { data } = await api.get('/caregiver/dashboard');
  dash.value = data;
}

onMounted(load);

async function logVital(patientId) {
  await api.post('/observations', { patient_id: patientId, ...vitalForm });
  vitalForm.value = '';
  vitalForm.notes = '';
  msg.value = 'Health observation logged for linked patient.';
  await load();
}
</script>
