<template>
  <div class="space-y-6">
    <!-- Top Safety & Welcome Banner -->
    <div class="card p-5 bg-gradient-to-r from-navy-900 to-medical-700 text-white flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <div class="text-xs uppercase tracking-wider text-tealcare-100 font-semibold">Patient Home Care Portal</div>
        <h2 class="text-2xl font-bold mt-0.5">Hello, {{ data?.patient?.name || authStore.user?.name }}</h2>
        <p class="text-sm text-slate-200 mt-1">
          Assigned Duty Doctor:
          <strong>{{ data?.profile?.assigned_duty_doctor?.name || 'Pending Assignment' }}</strong>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <router-link to="/patient/symptoms" class="btn-teal">Analyze Symptoms (AI)</router-link>
        <router-link to="/patient/admission" class="px-4 py-2.5 rounded-lg bg-white/15 hover:bg-white/25 text-white text-sm font-medium transition">
          Virtual Admission
        </router-link>
      </div>
    </div>

    <!-- KPI Grid -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Admission Status</div>
        <div class="mt-2 text-lg font-bold text-navy-900 capitalize">
          {{ (data?.latest_admission?.status || 'Not Admitted').replace('_', ' ') }}
        </div>
        <router-link to="/patient/admission" class="text-xs text-medical-600 hover:underline mt-1 inline-block">Manage admission →</router-link>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Recent Assessments</div>
        <div class="mt-2 text-2xl font-bold text-navy-900">{{ data?.recent_predictions?.length || 0 }}</div>
        <router-link to="/patient/predictions" class="text-xs text-medical-600 hover:underline mt-1 inline-block">View AI predictions →</router-link>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Active Care Plans</div>
        <div class="mt-2 text-2xl font-bold text-tealcare-700">{{ data?.active_care_plans?.length || 0 }}</div>
        <div class="text-xs text-slate-500 mt-1">Doctor-authored instructions</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Pending Reminders</div>
        <div class="mt-2 text-2xl font-bold text-amber-600">{{ data?.pending_reminders?.length || 0 }}</div>
        <div class="text-xs text-slate-500 mt-1">Scheduled follow-ups & checks</div>
      </div>
    </div>

    <!-- Main 2-column grid -->
    <div class="grid lg:grid-cols-12 gap-6">
      <!-- Left 7 cols -->
      <div class="lg:col-span-7 space-y-6">
        <!-- Active Care Plans + Local Plain-Language Explainer -->
        <div class="card p-5 space-y-4">
          <div class="flex items-center justify-between">
            <h3 class="font-bold text-navy-900">Doctor-Authored Care Plans</h3>
            <span class="badge bg-tealcare-50 text-tealcare-700">Physician Supervised</span>
          </div>
          <div v-if="!data?.active_care_plans?.length" class="text-sm text-slate-500 py-4 text-center">
            No active care plans yet. Your duty doctor will publish care instructions after reviewing your records.
          </div>
          <div v-for="plan in data?.active_care_plans || []" :key="plan.id" class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h4 class="font-bold text-navy-900 text-sm">{{ plan.title }}</h4>
                <div class="text-xs text-slate-500">By Dr. {{ plan.doctor?.name }} · Follow-up: {{ plan.follow_up_date || 'As advised' }}</div>
              </div>
              <button
                @click="explainPlan(plan)"
                :disabled="explainingId === plan.id"
                class="btn-secondary text-xs py-1.5 px-3 shrink-0"
              >
                {{ explainingId === plan.id ? 'Explaining...' : 'Explain in Plain Language' }}
              </button>
            </div>
            <p class="text-sm text-slate-700 whitespace-pre-line">{{ plan.instructions }}</p>

            <!-- Simplified Explanation Box -->
            <div v-if="plan.simplified_explanation" class="p-3.5 rounded-lg bg-tealcare-50 border border-tealcare-200 space-y-2">
              <div class="text-xs font-bold text-tealcare-800 uppercase">Simplified Patient Guidance (Local Rule-Based Explainer)</div>
              <ul class="space-y-1.5 text-xs text-slate-700 list-disc pl-4">
                <li v-for="step in plan.simplified_explanation.key_action_steps || []" :key="step.step">
                  {{ step.plain_guidance }}
                </li>
              </ul>
              <div v-if="plan.simplified_explanation.plain_language_glossary?.length" class="pt-1 border-t border-tealcare-200/70">
                <div class="text-[11px] font-semibold text-tealcare-800 mb-1">Medical Terms Explained:</div>
                <div class="flex flex-wrap gap-1.5">
                  <span
                    v-for="g in plan.simplified_explanation.plain_language_glossary"
                    :key="g.term"
                    class="px-2 py-0.5 rounded bg-white border border-tealcare-200 text-[11px] text-slate-700"
                  >
                    <strong>{{ g.term }}</strong>: {{ g.meaning }}
                  </span>
                </div>
              </div>
              <p class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded p-2">
                {{ plan.simplified_explanation.safety_reminder }}
              </p>
            </div>
          </div>
        </div>

        <!-- Recent AI Preliminary Assessments -->
        <div class="card p-5 space-y-4">
          <div class="flex items-center justify-between">
            <h3 class="font-bold text-navy-900">Recent Preliminary AI Assessments</h3>
            <router-link to="/patient/symptoms" class="text-xs font-semibold text-medical-600 hover:underline">+ New Assessment</router-link>
          </div>
          <div v-if="!data?.recent_predictions?.length" class="text-sm text-slate-500 py-4 text-center">
            No symptom assessments submitted yet.
          </div>
          <div v-for="p in data?.recent_predictions || []" :key="p.id" class="p-3.5 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <div class="flex items-center gap-2 flex-wrap">
                <span class="font-bold text-navy-900 text-sm">{{ p.predicted_disease }}</span>
                <span class="badge bg-medical-50 text-medical-700">{{ Math.round(p.confidence_score * 100) }}% alignment</span>
                <span
                  class="badge capitalize"
                  :class="p.review_status === 'reviewed' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'"
                >
                  {{ p.review_status.replace('_', ' ') }}
                </span>
              </div>
              <div class="text-xs text-slate-500 mt-1">
                Dept Suggestion: {{ p.recommended_department || 'General Medicine' }} · {{ formatDate(p.created_at) }}
              </div>
              <p v-if="p.doctor_assessment_notes" class="text-xs text-emerald-800 mt-1.5 bg-emerald-50 p-2 rounded">
                <strong>Doctor Note:</strong> {{ p.doctor_assessment_notes }}
              </p>
            </div>
            <router-link to="/patient/predictions" class="btn-secondary text-xs py-1.5 px-3 shrink-0">Details</router-link>
          </div>
        </div>
      </div>

      <!-- Right 5 cols -->
      <div class="lg:col-span-5 space-y-6">
        <!-- Reminders -->
        <div class="card p-5 space-y-3">
          <h3 class="font-bold text-navy-900">Pending Care Reminders</h3>
          <div v-if="!data?.pending_reminders?.length" class="text-sm text-slate-500">All reminders completed!</div>
          <div v-for="r in data?.pending_reminders || []" :key="r.id" class="p-3 rounded-lg border border-slate-200 flex items-start justify-between gap-2">
            <div>
              <div class="font-semibold text-sm text-navy-900">{{ r.title }}</div>
              <div class="text-xs text-slate-600 mt-0.5">{{ r.description }}</div>
              <div class="text-[11px] text-slate-400 mt-1">Due: {{ formatDate(r.due_at) }}</div>
            </div>
            <button @click="completeReminder(r.id)" class="btn-teal text-xs py-1 px-2.5 shrink-0">Done</button>
          </div>
        </div>

        <!-- Upcoming Video Consultations -->
        <div class="card p-5 space-y-3">
          <div class="flex items-center justify-between">
            <h3 class="font-bold text-navy-900">Upcoming Consultations</h3>
            <router-link to="/consultations" class="text-xs font-semibold text-medical-600 hover:underline">Manage →</router-link>
          </div>
          <div v-if="!data?.upcoming_consultations?.length" class="text-sm text-slate-500">No upcoming consultations scheduled.</div>
          <div v-for="c in data?.upcoming_consultations || []" :key="c.id" class="p-3 rounded-lg border border-medical-100 bg-medical-50/40 flex items-center justify-between gap-3">
            <div>
              <div class="font-semibold text-sm text-navy-900">Dr. {{ c.doctor?.name }}</div>
              <div class="text-xs text-slate-600">{{ c.department?.name || 'General Medicine' }} · {{ formatDate(c.scheduled_at) }}</div>
            </div>
            <router-link :to="`/consultations/${c.id}`" class="btn-primary text-xs py-1.5 px-3">Join Room</router-link>
          </div>
        </div>

        <!-- On-Demand Structured Health Summary & Rule-Based Risk Analysis -->
        <div class="card p-5 space-y-3">
          <div class="flex items-center justify-between">
            <h3 class="font-bold text-navy-900">Structured Health Summary</h3>
            <button @click="loadSummaryAndRisk" :disabled="loadingInsights" class="btn-secondary text-xs py-1.5 px-3">
              {{ loadingInsights ? 'Generating...' : 'Generate Summary' }}
            </button>
          </div>
          <div v-if="riskData" class="p-3 rounded-lg border text-xs space-y-1.5"
               :class="riskData.risk_level === 'High' ? 'bg-rose-50 border-rose-200' : 'bg-slate-50 border-slate-200'">
            <div class="flex items-center justify-between">
              <span class="font-bold text-navy-900">Rule-Based Health Risk (Non-ML):</span>
              <span class="badge bg-navy-900 text-white">{{ riskData.risk_level }} ({{ riskData.risk_score }}/100)</span>
            </div>
            <p class="text-[11px] text-slate-600">{{ riskData.disclaimer }}</p>
          </div>
          <div v-if="summaryData" class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs space-y-2">
            <p class="text-slate-700">{{ summaryData.summary?.patient_overview }}</p>
            <div class="grid grid-cols-2 gap-2 text-[11px] text-slate-600">
              <div><strong>Admissions:</strong> {{ summaryData.summary?.counts?.admissions }}</div>
              <div><strong>Predictions:</strong> {{ summaryData.summary?.counts?.predictions }}</div>
              <div><strong>Observations:</strong> {{ summaryData.summary?.counts?.observations }}</div>
              <div><strong>Reports:</strong> {{ summaryData.summary?.counts?.uploaded_reports }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const data = ref(null);
const explainingId = ref(null);
const loadingInsights = ref(false);
const summaryData = ref(null);
const riskData = ref(null);

async function loadDashboard() {
  const res = await api.get('/patient/dashboard');
  data.value = res.data;
}

onMounted(loadDashboard);

async function explainPlan(plan) {
  explainingId.value = plan.id;
  try {
    const res = await api.post(`/care-plans/${plan.id}/explain`);
    plan.simplified_explanation = res.data.explanation;
  } finally {
    explainingId.value = null;
  }
}

async function completeReminder(id) {
  await api.patch(`/reminders/${id}`, { status: 'completed' });
  await loadDashboard();
}

async function loadSummaryAndRisk() {
  if (!authStore.user?.id) return;
  loadingInsights.value = true;
  try {
    const [sumRes, riskRes] = await Promise.all([
      api.get(`/patients/${authStore.user.id}/summary`),
      api.get(`/patients/${authStore.user.id}/risk-analysis`),
    ]);
    summaryData.value = sumRes.data;
    riskData.value = riskRes.data;
  } finally {
    loadingInsights.value = false;
  }
}

function formatDate(iso) {
  if (!iso) return '—';
  return new Date(iso).toLocaleString();
}
</script>
