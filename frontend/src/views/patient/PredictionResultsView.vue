<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-navy-900">Preliminary Disease Prediction History</h2>
        <p class="text-sm text-slate-500">All predictions are preliminary, non-diagnostic, and reviewed by your duty doctor.</p>
      </div>
      <router-link to="/patient/symptoms" class="btn-primary">+ New Symptom Assessment</router-link>
    </div>

    <div v-if="loading" class="card p-8 text-center text-slate-500 text-sm">Loading prediction history...</div>
    <div v-else-if="predictions.length === 0" class="card p-10 text-center space-y-3">
      <p class="text-slate-600 text-sm">No symptom assessments have been recorded yet.</p>
      <router-link to="/patient/symptoms" class="btn-primary">Start Your First Symptom Assessment</router-link>
    </div>

    <div v-else class="space-y-4">
      <div v-for="p in predictions" :key="p.id" class="card p-5 space-y-4">
        <div class="flex flex-col md:flex-row md:items-start justify-between gap-3 pb-3 border-b border-slate-100">
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h3 class="text-lg font-bold text-navy-900">{{ p.predicted_disease }}</h3>
              <span class="badge bg-medical-50 text-medical-700">{{ Math.round(p.confidence_score * 100) }}% relative score</span>
              <span v-if="p.emergency_flag" class="badge bg-rose-100 text-rose-800">Urgent Flag</span>
              <span
                class="badge capitalize"
                :class="p.review_status === 'reviewed' ? 'bg-emerald-100 text-emerald-800' : p.review_status === 'overridden' ? 'bg-purple-100 text-purple-800' : 'bg-amber-100 text-amber-800'"
              >
                Doctor Status: {{ p.review_status.replace('_', ' ') }}
              </span>
            </div>
            <div class="text-xs text-slate-500 mt-1">
              Assessed: {{ new Date(p.created_at).toLocaleString() }} · Model: {{ p.model_name }} v{{ p.model_version }} · Suggested Dept: <strong>{{ p.recommended_department || 'General Medicine' }}</strong>
            </div>
          </div>
          <div class="text-xs text-right text-slate-500">
            Patient: <strong class="text-navy-900">{{ p.patient?.name }}</strong>
            <span v-if="p.patient?.patient_profile?.age"> ({{ p.patient.patient_profile.age }} yrs)</span>
          </div>
        </div>

        <!-- Selected Symptoms -->
        <div>
          <div class="text-xs font-semibold text-slate-600 mb-1.5">Submitted Model Symptoms ({{ p.submission?.symptom_count || 0 }}):</div>
          <div class="flex flex-wrap gap-1.5">
            <span
              v-for="s in p.submission?.selected_symptoms || []"
              :key="s"
              class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-xs text-slate-700 capitalize"
            >
              {{ s.replace(/_/g, ' ') }}
            </span>
          </div>
          <p v-if="p.submission?.additional_description" class="text-xs text-slate-600 mt-2 bg-slate-50 p-2.5 rounded border border-slate-100">
            <strong>Additional Patient Notes (Separate from ML):</strong> {{ p.submission.additional_description }}
          </p>
        </div>

        <!-- Top 3 -->
        <div class="grid sm:grid-cols-3 gap-2">
          <div v-for="tp in p.top_predictions || []" :key="tp.disease" class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
            <div class="font-semibold text-navy-900">{{ tp.disease }}</div>
            <div class="text-slate-500 mt-0.5">{{ tp.confidence_percent }}% · {{ tp.recommended_department }}</div>
          </div>
        </div>

        <!-- Doctor review -->
        <div v-if="p.doctor_assessment_notes" class="p-3.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
          <div class="font-bold">Reviewed by Dr. {{ p.reviewer?.name || 'Physician' }} ({{ p.reviewed_at ? new Date(p.reviewed_at).toLocaleString() : '' }})</div>
          <p class="mt-1">{{ p.doctor_assessment_notes }}</p>
        </div>

        <p class="text-[11px] text-amber-800 bg-amber-50/70 border border-amber-200/80 rounded p-2.5">
          {{ p.disclaimer }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../services/api';

const predictions = ref([]);
const loading = ref(true);

onMounted(async () => {
  try {
    const { data } = await api.get('/predictions');
    predictions.value = data.predictions || [];
  } finally {
    loading.value = false;
  }
});
</script>
