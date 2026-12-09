<template>
  <div v-if="chart" class="space-y-6">
    <!-- Header -->
    <div class="card p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-navy-900 text-white">
      <div>
        <div class="text-xs text-tealcare-100 uppercase font-semibold">Unified Patient Clinical Chart</div>
        <h2 class="text-2xl font-bold">{{ chart.patient.name }}</h2>
        <div class="text-xs text-slate-300 mt-1">
          {{ chart.profile?.age ?? '?' }} yrs · {{ chart.profile?.gender || 'Unspecified' }} · Blood: {{ chart.profile?.blood_group || '—' }} · Phone: {{ chart.patient.phone || '—' }}
        </div>
      </div>
      <div class="flex flex-wrap gap-2">
        <button @click="loadAiInsights" :disabled="loadingAi" class="btn-teal text-xs">
          {{ loadingAi ? 'Loading...' : 'Refresh Health Summary & Risk' }}
        </button>
        <router-link :to="authStore.homePathForRole()" class="px-3.5 py-2 rounded-lg bg-white/15 hover:bg-white/25 text-xs font-semibold">
          ← Back to Dashboard
        </router-link>
      </div>
    </div>

    <div v-if="feedback" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ feedback }}</div>

    <!-- AI Summary & Rule-Based Risk Row -->
    <div v-if="summary || risk" class="grid lg:grid-cols-2 gap-4">
      <div v-if="summary" class="card p-5 space-y-2 text-xs">
        <div class="font-bold text-navy-900 uppercase">Structured Patient Health Summary</div>
        <p class="text-slate-700">{{ summary.summary?.patient_overview }}</p>
        <div class="text-slate-600"><strong>Conditions:</strong> {{ summary.summary?.medical_history?.existing_conditions }}</div>
        <div class="text-slate-600"><strong>Medications:</strong> {{ summary.summary?.medical_history?.current_medications }}</div>
        <div class="text-slate-600"><strong>Allergies:</strong> {{ (summary.summary?.medical_history?.allergies || []).join(', ') }}</div>
      </div>
      <div v-if="risk" class="card p-5 space-y-2 text-xs">
        <div class="flex items-center justify-between">
          <span class="font-bold text-navy-900 uppercase">Rule-Based Health Risk (Non-ML)</span>
          <span class="badge bg-navy-900 text-white">{{ risk.risk_level }} ({{ risk.risk_score }}/100)</span>
        </div>
        <div v-for="(al, i) in risk.alerts || []" :key="i" class="p-2 rounded bg-rose-50 text-rose-800 border border-rose-200">{{ al.message }}</div>
        <div v-for="(tr, i) in risk.trends || []" :key="'t'+i" class="p-2 rounded bg-medical-50 text-navy-900">{{ tr.detail }}</div>
        <div class="text-[11px] text-slate-500">{{ risk.disclaimer }}</div>
      </div>
    </div>

    <!-- AI Predictions Review Section -->
    <div class="card p-5 space-y-4">
      <h3 class="font-bold text-navy-900">Preliminary AI Predictions & Clinical Review</h3>
      <div v-if="!chart.predictions?.length" class="text-sm text-slate-500">No symptom predictions submitted by this patient.</div>
      <div v-for="p in chart.predictions || []" :key="p.id" class="p-4 rounded-xl border border-slate-200 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="font-bold text-navy-900">{{ p.predicted_disease }}</span>
            <span class="badge bg-medical-50 text-medical-700">{{ Math.round(p.confidence_score * 100) }}% alignment</span>
            <span class="badge bg-tealcare-50 text-tealcare-800">Suggested: {{ p.recommended_department || 'General Medicine' }}</span>
            <span class="badge capitalize" :class="p.review_status === 'reviewed' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
              {{ p.review_status.replace('_', ' ') }}
            </span>
          </div>
          <span class="text-xs text-slate-400">{{ new Date(p.created_at).toLocaleString() }}</span>
        </div>

        <div class="flex flex-wrap gap-1">
          <span v-for="s in p.submission?.selected_symptoms || []" :key="s" class="px-2 py-0.5 rounded bg-slate-100 text-xs text-slate-700 capitalize">
            {{ s.replace(/_/g, ' ') }}
          </span>
        </div>
        <p v-if="p.submission?.additional_description" class="text-xs text-slate-600">
          <strong>Patient Free-Text Description:</strong> {{ p.submission.additional_description }}
        </p>

        <!-- Review Form -->
        <div class="grid sm:grid-cols-12 gap-2 pt-2 border-t border-slate-100">
          <select v-model="reviewForms[p.id].review_status" class="input-field sm:col-span-3 text-xs">
            <option value="reviewed">Reviewed & Confirmed for Plan</option>
            <option value="needs_followup">Needs Follow-Up Assessment</option>
            <option value="overridden">Overridden by Physician</option>
          </select>
          <input
            v-model="reviewForms[p.id].doctor_assessment_notes"
            placeholder="Enter doctor clinical assessment notes..."
            class="input-field sm:col-span-7 text-xs"
          />
          <button @click="submitPredictionReview(p.id)" class="btn-primary sm:col-span-2 text-xs">Save Review</button>
        </div>
      </div>
    </div>

    <!-- Clinical Action Forms Grid -->
    <div class="grid lg:grid-cols-2 gap-6">
      <!-- Create Care Plan -->
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Create Care Plan & Instructions</h3>
        <form @submit.prevent="createCarePlan" class="space-y-3">
          <input v-model="careForm.title" required placeholder="Care Plan Title" class="input-field text-sm" />
          <textarea v-model="careForm.instructions" required rows="3" placeholder="Doctor-authored care instructions (one per line for clear patient breakdown)..." class="input-field text-sm"></textarea>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="label-field">Follow-Up Date</label>
              <input v-model="careForm.follow_up_date" type="date" class="input-field text-sm" />
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-700 pt-6">
              <input type="checkbox" v-model="careForm.approved_for_caregiver" class="rounded" />
              Share with authorized caregiver
            </label>
          </div>
          <button type="submit" class="btn-teal w-full text-sm">Publish Care Plan</button>
        </form>
      </div>

      <!-- Add Clinical Note -->
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Add Clinical Doctor Note</h3>
        <form @submit.prevent="createNote" class="space-y-3">
          <div class="grid grid-cols-2 gap-3">
            <input v-model="noteForm.title" required placeholder="Note Title" class="input-field text-sm" />
            <select v-model="noteForm.note_type" class="input-field text-sm">
              <option value="clinical_observation">Clinical Observation</option>
              <option value="prediction_review">Prediction Review</option>
              <option value="specialist_opinion">Specialist Opinion</option>
              <option value="followup">Follow-up Note</option>
            </select>
          </div>
          <textarea v-model="noteForm.content" required rows="3" placeholder="Clinical observations, vitals interpretation, care direction..." class="input-field text-sm"></textarea>
          <button type="submit" class="btn-primary w-full text-sm">Save Doctor Note</button>
        </form>
      </div>

      <!-- Assign Specialist Doctor (Duty Doctor / Admin) -->
      <div v-if="authStore.user?.role !== 'specialist_doctor'" class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Assign Specialist Doctor</h3>
        <form @submit.prevent="assignSpecialist" class="space-y-3">
          <select v-model="specForm.specialist_doctor_id" required class="input-field text-sm">
            <option value="">Select verified specialist...</option>
            <option v-for="sp in specialists" :key="sp.id" :value="sp.id">
              {{ sp.name }} — {{ sp.doctor_profile?.department?.name || 'Specialist' }}
            </option>
          </select>
          <select v-model="specForm.priority" class="input-field text-sm">
            <option value="normal">Normal Priority</option>
            <option value="priority">Priority Referral</option>
            <option value="urgent">Urgent Referral</option>
          </select>
          <textarea v-model="specForm.reason" required rows="2" placeholder="Clinical referral reason..." class="input-field text-sm"></textarea>
          <button type="submit" class="btn-primary w-full text-sm">Refer to Specialist</button>
        </form>
      </div>

      <!-- Schedule Video Consultation & Create Patient Reminder -->
      <div class="card p-5 space-y-4">
        <h3 class="font-bold text-navy-900">Schedule Video Consultation & Reminders</h3>
        <form @submit.prevent="scheduleConsult" class="flex gap-2 items-end">
          <div class="flex-1">
            <label class="label-field">Video Consultation Date & Time</label>
            <input v-model="consultAt" type="datetime-local" required class="input-field text-sm" />
          </div>
          <button type="submit" class="btn-teal text-xs py-2.5">Schedule Room</button>
        </form>

        <form @submit.prevent="createReminder" class="space-y-2 pt-3 border-t border-slate-100">
          <div class="label-field">Create Patient Follow-Up Reminder</div>
          <div class="grid grid-cols-2 gap-2">
            <input v-model="remForm.title" required placeholder="Reminder title" class="input-field text-xs" />
            <input v-model="remForm.due_at" type="datetime-local" required class="input-field text-xs" />
          </div>
          <input v-model="remForm.description" placeholder="Reminder details..." class="input-field text-xs" />
          <button type="submit" class="btn-secondary w-full text-xs">Send Reminder to Patient</button>
        </form>
      </div>
    </div>

    <!-- Health Observations & Reports -->
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Health Observations ({{ chart.observations?.length || 0 }})</h3>
        <div class="space-y-2 max-h-72 overflow-y-auto">
          <div v-for="o in chart.observations || []" :key="o.id" class="p-3 rounded-lg border border-slate-200 flex items-center justify-between text-xs">
            <div>
              <strong class="capitalize text-navy-900">{{ o.observation_type.replace('_', ' ') }}:</strong> {{ o.value }} {{ o.unit }}
              <span class="ml-1 badge" :class="o.is_clinically_verified ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'">
                {{ o.is_clinically_verified ? 'Verified' : 'Patient-Entered' }}
              </span>
              <div class="text-[11px] text-slate-400">{{ new Date(o.recorded_at).toLocaleString() }}</div>
            </div>
            <button v-if="!o.is_clinically_verified" @click="verifyObs(o.id)" class="btn-secondary text-[11px] py-1 px-2">
              Verify Reading
            </button>
          </div>
        </div>
      </div>

      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Uploaded Medical Reports ({{ chart.reports?.length || 0 }})</h3>
        <div v-if="!chart.reports?.length" class="text-xs text-slate-500">No medical reports uploaded.</div>
        <div v-for="r in chart.reports || []" :key="r.id" class="p-3 rounded-lg border border-slate-200 flex items-center justify-between text-xs gap-2">
          <div>
            <div class="font-semibold text-navy-900">{{ r.title }}</div>
            <div class="text-slate-500">{{ r.original_filename }}</div>
          </div>
          <div class="flex gap-1.5">
            <button @click="downloadReport(r)" class="btn-secondary text-[11px] py-1 px-2">Download</button>
            <button v-if="!r.doctor_reviewed" @click="markReportReviewed(r.id)" class="btn-teal text-[11px] py-1 px-2">Mark Reviewed</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const route = useRoute();
const patientId = Number(route.params.id);

const chart = ref(null);
const specialists = ref([]);
const summary = ref(null);
const risk = ref(null);
const loadingAi = ref(false);
const feedback = ref('');
const reviewForms = reactive({});

const careForm = reactive({ title: '', instructions: '', follow_up_date: '', approved_for_caregiver: true });
const noteForm = reactive({ title: '', note_type: 'clinical_observation', content: '', is_visible_to_patient: true });
const specForm = reactive({ specialist_doctor_id: '', priority: 'normal', reason: '' });
const remForm = reactive({ title: '', description: '', reminder_type: 'follow_up', due_at: '' });
const consultAt = ref('');

async function loadChart() {
  const { data } = await api.get(`/doctor/patients/${patientId}`);
  chart.value = data;
  for (const p of data.predictions || []) {
    reviewForms[p.id] = {
      review_status: p.review_status === 'pending_review' ? 'reviewed' : p.review_status,
      doctor_assessment_notes: p.doctor_assessment_notes || '',
    };
  }
}

async function loadAiInsights() {
  loadingAi.value = true;
  try {
    const [sRes, rRes] = await Promise.all([
      api.get(`/patients/${patientId}/summary`),
      api.get(`/patients/${patientId}/risk-analysis`),
    ]);
    summary.value = sRes.data;
    risk.value = rRes.data;
  } finally {
    loadingAi.value = false;
  }
}

onMounted(async () => {
  await loadChart();
  if (authStore.user?.role !== 'specialist_doctor') {
    try {
      const { data } = await api.get('/doctor/dashboard');
      specialists.value = data.specialists || [];
    } catch {
      // ignore
    }
  }
  loadAiInsights();
});

async function submitPredictionReview(predId) {
  await api.patch(`/predictions/${predId}/review`, reviewForms[predId]);
  feedback.value = `Prediction #${predId} clinical review saved and patient notified.`;
  await loadChart();
}

async function createCarePlan() {
  await api.post('/care-plans', { patient_id: patientId, ...careForm });
  careForm.title = '';
  careForm.instructions = '';
  feedback.value = 'Care plan published with plain-language explanation.';
  await loadChart();
}

async function createNote() {
  await api.post('/doctor-notes', { patient_id: patientId, ...noteForm });
  noteForm.title = '';
  noteForm.content = '';
  feedback.value = 'Doctor note recorded.';
  await loadChart();
}

async function assignSpecialist() {
  await api.post('/specialist-assignments', { patient_id: patientId, ...specForm });
  specForm.reason = '';
  feedback.value = 'Specialist doctor assigned and notified.';
  await loadChart();
}

async function scheduleConsult() {
  await api.post('/consultations', { patient_id: patientId, scheduled_at: consultAt.value });
  consultAt.value = '';
  feedback.value = 'Video consultation scheduled.';
  await loadChart();
}

async function createReminder() {
  await api.post('/reminders', { patient_id: patientId, ...remForm });
  remForm.title = '';
  remForm.description = '';
  feedback.value = 'Patient reminder sent.';
  await loadChart();
}

async function verifyObs(id) {
  await api.patch(`/observations/${id}/verify`, {});
  feedback.value = 'Vital observation marked as clinically verified.';
  await loadChart();
}

async function markReportReviewed(id) {
  await api.patch(`/reports/${id}/review`, {});
  feedback.value = 'Medical report marked as reviewed.';
  await loadChart();
}

async function downloadReport(r) {
  const res = await api.get(`/reports/${r.id}/download`, { responseType: 'blob' });
  const url = URL.createObjectURL(res.data);
  const a = document.createElement('a');
  a.href = url;
  a.download = r.original_filename;
  a.click();
  URL.revokeObjectURL(url);
}
</script>
