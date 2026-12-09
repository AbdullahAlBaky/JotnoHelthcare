<template>
  <div class="space-y-6">
    <!-- Top Row: Submit Observation + Rule-Based Risk Analysis -->
    <div class="grid lg:grid-cols-12 gap-6">
      <div class="lg:col-span-5 card p-6 space-y-4">
        <h2 class="text-lg font-bold text-navy-900">Record Health Observation</h2>
        <p class="text-xs text-slate-500">
          Home measurements are tagged as <strong>Patient-Entered</strong> until reviewed and verified by a doctor.
        </p>

        <div v-if="msg" class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{{ msg }}</div>

        <form @submit.prevent="recordObservation" class="space-y-3">
          <div>
            <label class="label-field">Measurement Type</label>
            <select v-model="form.observation_type" @change="syncUnit" class="input-field">
              <option value="temperature">Body Temperature (°C)</option>
              <option value="blood_pressure">Blood Pressure (mmHg, e.g. 120/80)</option>
              <option value="heart_rate">Heart Rate (bpm)</option>
              <option value="oxygen_saturation">Oxygen Saturation — SpO2 (%)</option>
              <option value="blood_glucose">Blood Glucose (mg/dL)</option>
              <option value="weight">Body Weight (kg)</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="label-field">Value</label>
              <input v-model="form.value" required class="input-field" :placeholder="placeholderForType" />
            </div>
            <div>
              <label class="label-field">Unit</label>
              <input v-model="form.unit" required class="input-field" />
            </div>
          </div>
          <div>
            <label class="label-field">Notes (Optional)</label>
            <input v-model="form.notes" class="input-field" placeholder="e.g. Resting morning measurement" />
          </div>
          <button type="submit" :disabled="saving" class="btn-primary w-full">
            {{ saving ? 'Saving...' : 'Submit Observation' }}
          </button>
        </form>
      </div>

      <!-- Rule-Based Risk & Trend Analysis (Explicitly Non-ML) -->
      <div class="lg:col-span-7 card p-6 space-y-4">
        <div class="flex items-center justify-between flex-wrap gap-2">
          <div>
            <h2 class="text-lg font-bold text-navy-900">Health Risk & Trend Analysis</h2>
            <p class="text-xs text-slate-500">Transparent rule-based physiological threshold & trend engine (NOT an ML diagnosis).</p>
          </div>
          <button @click="loadRisk" class="btn-secondary text-xs py-1.5 px-3">Refresh Analysis</button>
        </div>

        <div v-if="risk" class="space-y-3">
          <div class="flex items-center justify-between p-4 rounded-xl border"
               :class="risk.risk_level === 'High' ? 'bg-rose-50 border-rose-200' : risk.risk_level === 'Elevated' ? 'bg-amber-50 border-amber-200' : 'bg-tealcare-50 border-tealcare-200'">
            <div>
              <div class="text-xs font-semibold uppercase text-slate-600">{{ risk.analysis_type }}</div>
              <div class="text-xl font-extrabold text-navy-900 mt-0.5">Risk Level: {{ risk.risk_level }}</div>
            </div>
            <div class="text-right">
              <div class="text-2xl font-extrabold text-navy-900">{{ risk.risk_score }}/100</div>
              <div class="text-[11px] text-slate-500">{{ risk.observations_analyzed }} readings analyzed</div>
            </div>
          </div>

          <div v-if="risk.alerts?.length" class="space-y-1.5">
            <div class="text-xs font-bold text-rose-700 uppercase">Threshold Alerts</div>
            <div v-for="(al, idx) in risk.alerts" :key="idx" class="p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-900">
              <strong class="uppercase">{{ al.severity }}:</strong> {{ al.message }}
            </div>
          </div>

          <div v-if="risk.trends?.length" class="space-y-1.5">
            <div class="text-xs font-bold text-navy-900 uppercase">Detected Trends</div>
            <div v-for="(tr, idx) in risk.trends" :key="idx" class="p-2.5 rounded-lg bg-medical-50 border border-medical-100 text-xs text-navy-900">
              {{ tr.detail }}
            </div>
          </div>

          <div v-if="risk.missing_monitoring_flags?.length" class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-600 space-y-1">
            <div class="font-semibold text-slate-700">Monitoring Gaps:</div>
            <div v-for="(mf, i) in risk.missing_monitoring_flags" :key="i">• {{ mf }}</div>
          </div>

          <p class="text-[11px] text-slate-500">{{ risk.disclaimer }}</p>
        </div>
      </div>
    </div>

    <!-- Chart.js Vital Trends -->
    <div class="card p-6 space-y-4">
      <div class="flex items-center justify-between flex-wrap gap-3">
        <h3 class="font-bold text-navy-900">Vital Sign Trend Chart</h3>
        <select v-model="chartMetric" class="input-field w-56">
          <option value="temperature">Temperature (°C)</option>
          <option value="heart_rate">Heart Rate (bpm)</option>
          <option value="oxygen_saturation">Oxygen Saturation (%)</option>
          <option value="blood_pressure">Blood Pressure (Systolic mmHg)</option>
          <option value="blood_glucose">Blood Glucose (mg/dL)</option>
          <option value="weight">Weight (kg)</option>
        </select>
      </div>
      <div class="h-64">
        <Line v-if="chartData.labels.length" :data="chartData" :options="chartOptions" />
        <div v-else class="h-full flex items-center justify-center text-sm text-slate-400">
          No numeric data recorded yet for {{ chartMetric.replace('_', ' ') }}.
        </div>
      </div>
    </div>

    <!-- History Table -->
    <div class="card p-6 space-y-4">
      <h3 class="font-bold text-navy-900">Observation History</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs sm:text-sm">
          <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
            <tr>
              <th class="px-3 py-2.5">Date & Time</th>
              <th class="px-3 py-2.5">Type</th>
              <th class="px-3 py-2.5">Reading</th>
              <th class="px-3 py-2.5">Source / Verification</th>
              <th class="px-3 py-2.5">Alert</th>
              <th class="px-3 py-2.5">Notes</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="o in observations" :key="o.id">
              <td class="px-3 py-2.5 text-slate-600">{{ new Date(o.recorded_at).toLocaleString() }}</td>
              <td class="px-3 py-2.5 font-medium capitalize text-navy-900">{{ o.observation_type.replace('_', ' ') }}</td>
              <td class="px-3 py-2.5 font-bold text-navy-900">{{ o.value }} {{ o.unit }}</td>
              <td class="px-3 py-2.5">
                <span v-if="o.is_clinically_verified" class="badge bg-emerald-100 text-emerald-800">Clinically Verified</span>
                <span v-else class="badge bg-slate-100 text-slate-700">Patient-Entered</span>
              </td>
              <td class="px-3 py-2.5">
                <span class="badge capitalize" :class="alertClass(o.alert_level)">{{ o.alert_level }}</span>
              </td>
              <td class="px-3 py-2.5 text-slate-500 text-xs">{{ o.notes || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Line } from 'vue-chartjs';
import {
  CategoryScale,
  Chart as ChartJS,
  Filler,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Title,
  Tooltip,
} from 'chart.js';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend, Filler);

const observations = ref([]);
const risk = ref(null);
const saving = ref(false);
const msg = ref('');
const chartMetric = ref('temperature');

const unitMap = {
  temperature: '°C',
  blood_pressure: 'mmHg',
  heart_rate: 'bpm',
  oxygen_saturation: '%',
  blood_glucose: 'mg/dL',
  weight: 'kg',
};

const form = reactive({
  observation_type: 'temperature',
  value: '',
  unit: '°C',
  notes: '',
});

const placeholderForType = computed(() => {
  const m = { temperature: '37.2', blood_pressure: '120/80', heart_rate: '76', oxygen_saturation: '98', blood_glucose: '105', weight: '68' };
  return m[form.observation_type] || '';
});

function syncUnit() {
  form.unit = unitMap[form.observation_type] || '';
}

async function loadObservations() {
  const { data } = await api.get('/observations');
  observations.value = data.observations || [];
}

async function loadRisk() {
  if (!authStore.user?.id) return;
  try {
    const { data } = await api.get(`/patients/${authStore.user.id}/risk-analysis`);
    risk.value = data;
  } catch {
    // ignore if ML service offline
  }
}

onMounted(async () => {
  await Promise.all([loadObservations(), loadRisk()]);
});

async function recordObservation() {
  saving.value = true;
  msg.value = '';
  try {
    await api.post('/observations', form);
    form.value = '';
    form.notes = '';
    msg.value = 'Health observation saved.';
    await Promise.all([loadObservations(), loadRisk()]);
  } finally {
    saving.value = false;
  }
}

const chartData = computed(() => {
  const filtered = observations.value
    .filter((o) => o.observation_type === chartMetric.value && o.value_numeric !== null)
    .slice()
    .reverse();

  return {
    labels: filtered.map((o) => new Date(o.recorded_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })),
    datasets: [
      {
        label: `${chartMetric.value.replace('_', ' ')} (${unitMap[chartMetric.value] || ''})`,
        data: filtered.map((o) => o.value_numeric),
        borderColor: '#1d4ed8',
        backgroundColor: 'rgba(29, 78, 216, 0.12)',
        tension: 0.3,
        fill: true,
      },
    ],
  };
});

const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: true } },
};

function alertClass(lvl) {
  if (lvl === 'critical' || lvl === 'high') return 'bg-rose-100 text-rose-800';
  if (lvl === 'moderate') return 'bg-amber-100 text-amber-800';
  return 'bg-emerald-50 text-emerald-700';
}
</script>
