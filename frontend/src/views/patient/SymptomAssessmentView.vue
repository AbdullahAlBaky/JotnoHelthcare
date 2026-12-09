<template>
  <div class="space-y-6">
    <!-- Non-Diagnostic Safety Banner -->
    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm flex items-start gap-3">
      <AlertTriangle class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
      <div>
        <strong>Preliminary AI-Assisted Triage Only (Not a Medical Diagnosis):</strong>
        Select your symptoms from the validated clinical symptom checklist below. Every prediction is sent to your assigned duty doctor for review. If you have a medical emergency (severe chest pain, breathing distress, fainting), seek immediate emergency care.
      </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
      <!-- Left 8 cols: Structured Multi-Symptom Selector -->
      <div class="lg:col-span-8 card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-200">
          <div>
            <h2 class="text-lg font-bold text-navy-900">Structured Symptom Assessment Form</h2>
            <p class="text-xs text-slate-500">
              Showing {{ allSymptoms.length }} validated features synchronized directly with the trained ML model.
            </p>
          </div>
          <span class="badge bg-medical-50 text-medical-700">{{ selectedFeatures.length }} selected</span>
        </div>

        <!-- Auto-populated Patient Info (Required by Section 6C) -->
        <div class="grid sm:grid-cols-2 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
          <div>
            <label class="label-field">Patient Name (Auto-populated)</label>
            <input :value="patientName" type="text" readonly class="input-field bg-slate-100 text-slate-700 cursor-not-allowed" />
          </div>
          <div>
            <label class="label-field">Patient Age (Auto-populated)</label>
            <input :value="patientAgeDisplay" type="text" readonly class="input-field bg-slate-100 text-slate-700 cursor-not-allowed" />
          </div>
        </div>

        <!-- Search & Category Filter -->
        <div class="space-y-3">
          <div>
            <label class="label-field">Search Supported Symptoms</label>
            <div class="relative">
              <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
              <input
                v-model="searchQuery"
                type="text"
                class="input-field pl-10"
                placeholder="Type to filter symptoms (e.g. fever, headache, cough, rash, stomach pain)..."
              />
            </div>
          </div>

          <div class="flex flex-wrap gap-1.5">
            <button
              type="button"
              @click="selectedCategory = 'ALL'"
              class="px-2.5 py-1 rounded-full text-xs font-medium border transition"
              :class="selectedCategory === 'ALL' ? 'bg-navy-900 text-white border-navy-900' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50'"
            >
              All ({{ allSymptoms.length }})
            </button>
            <button
              v-for="cat in categories"
              :key="cat"
              type="button"
              @click="selectedCategory = cat"
              class="px-2.5 py-1 rounded-full text-xs font-medium border transition"
              :class="selectedCategory === cat ? 'bg-medical-600 text-white border-medical-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50'"
            >
              {{ cat }}
            </button>
          </div>
        </div>

        <!-- Selectable Symptom Checkboxes -->
        <div>
          <label class="label-field">Select Your Symptoms ({{ filteredSymptoms.length }} matching)</label>
          <div class="grid sm:grid-cols-2 md:grid-cols-3 gap-2.5 max-h-[380px] overflow-y-auto p-1 pr-2">
            <label
              v-for="sym in filteredSymptoms"
              :key="sym.feature_name"
              class="flex items-center gap-2.5 p-2.5 rounded-lg border cursor-pointer text-sm transition select-none"
              :class="isSelected(sym.feature_name)
                ? 'bg-medical-50 border-medical-500 text-navy-900 font-medium shadow-sm'
                : 'bg-white border-slate-200 text-slate-700 hover:border-medical-300 hover:bg-slate-50'"
            >
              <input
                type="checkbox"
                :value="sym.feature_name"
                v-model="selectedFeatures"
                class="w-4 h-4 rounded text-medical-600 border-slate-300 focus:ring-medical-500"
              />
              <span class="leading-tight text-xs">{{ sym.label }}</span>
            </label>
          </div>
          <div v-if="!loadingSymptoms && filteredSymptoms.length === 0" class="text-center py-6 text-sm text-slate-500">
            No supported model symptoms match "{{ searchQuery }}".
          </div>
        </div>

        <!-- Separate Optional Free-Text Description -->
        <div class="pt-2 border-t border-slate-200">
          <label class="label-field">Optional Additional Symptom Description (For Doctor Review Only)</label>
          <textarea
            v-model="additionalDescription"
            rows="3"
            class="input-field"
            placeholder="Describe onset, duration, severity, or context for your duty doctor..."
          ></textarea>
          <p class="text-[11px] text-slate-500 mt-1">
            Stored separately for physician review — free-text notes are <strong>not</strong> fed as model features.
          </p>
        </div>
      </div>

      <!-- Right 4 cols: Selected Symptoms Panel + Submit + Result -->
      <div class="lg:col-span-4 space-y-5">
        <div class="card p-5 space-y-4 sticky top-20">
          <div class="flex items-center justify-between">
            <h3 class="font-bold text-navy-900">Selected Symptoms Panel</h3>
            <button
              v-if="selectedFeatures.length"
              type="button"
              @click="selectedFeatures = []"
              class="text-xs text-rose-600 hover:underline font-medium"
            >
              Clear All
            </button>
          </div>

          <div v-if="selectedFeatures.length === 0" class="p-4 rounded-lg bg-slate-50 border border-dashed border-slate-300 text-xs text-slate-500 text-center">
            No symptoms selected yet. Check one or more symptoms from the list to run preliminary analysis.
          </div>

          <div v-else class="flex flex-wrap gap-2 max-h-56 overflow-y-auto">
            <span
              v-for="fname in selectedFeatures"
              :key="fname"
              class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-medical-50 border border-medical-200 text-medical-800 text-xs font-medium"
            >
              {{ labelForFeature(fname) }}
              <button
                type="button"
                @click="removeSymptom(fname)"
                class="w-4 h-4 rounded-full bg-medical-200/70 hover:bg-rose-500 hover:text-white flex items-center justify-center text-[10px] font-bold transition"
                :title="`Remove ${labelForFeature(fname)}`"
              >
                ×
              </button>
            </span>
          </div>

          <div v-if="errorMsg" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs">
            {{ errorMsg }}
          </div>

          <button
            type="button"
            @click="analyzeSymptoms"
            :disabled="submitting || selectedFeatures.length === 0"
            class="btn-primary w-full py-3 text-sm font-semibold"
          >
            {{ submitting ? 'Running Local ML Model...' : `Analyze Symptoms (${selectedFeatures.length})` }}
          </button>

          <p class="text-[11px] text-slate-500 text-center">
            Validates symptoms in Laravel → Predicts via local Flask `.pkl` model → Saves to SQLite → Alerts Duty Doctor.
          </p>
        </div>

        <!-- Immediate Preliminary Result Card -->
        <div v-if="result" class="card p-5 border-2 border-medical-500 space-y-4">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-medical-700">Preliminary AI Result</span>
            <span class="badge bg-amber-100 text-amber-800">Pending Doctor Review</span>
          </div>

          <div v-if="result.prediction.emergency_flag" class="p-3 rounded-lg bg-rose-600 text-white text-xs space-y-1">
            <div class="font-bold">URGENT ATTENTION NOTICE</div>
            <div>{{ result.ml_details?.emergency_guidance }}</div>
          </div>

          <div>
            <div class="text-xs text-slate-500">Preliminary Predicted Category</div>
            <div class="text-xl font-extrabold text-navy-900">{{ result.prediction.predicted_disease }}</div>
            <div class="mt-2">
              <div class="flex justify-between text-xs mb-1">
                <span class="text-slate-600">Relative Model Alignment Score</span>
                <span class="font-bold text-medical-700">{{ Math.round(result.prediction.confidence_score * 100) }}%</span>
              </div>
              <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                <div class="h-full bg-medical-600 rounded-full" :style="{ width: `${Math.round(result.prediction.confidence_score * 100)}%` }"></div>
              </div>
              <p class="text-[11px] text-slate-500 mt-1">
                Not a guaranteed probability of disease — preliminary alignment score only.
              </p>
            </div>
          </div>

          <div v-if="result.prediction.low_symptom_warning" class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
            {{ result.prediction.low_symptom_warning }}
          </div>

          <div class="space-y-1.5">
            <div class="text-xs font-semibold text-slate-600">Top Preliminary Categories</div>
            <div v-for="tp in result.prediction.top_predictions" :key="tp.disease" class="flex items-center justify-between text-xs p-2 rounded bg-slate-50 border border-slate-100">
              <span class="font-medium text-navy-900">{{ tp.disease }}</span>
              <span class="text-slate-600 font-semibold">{{ tp.confidence_percent }}% · {{ tp.recommended_department }}</span>
            </div>
          </div>

          <div class="p-3 rounded-lg bg-tealcare-50 border border-tealcare-200 text-xs">
            <div class="font-semibold text-tealcare-800">Preliminary Specialist Department:</div>
            <div class="text-navy-900 font-bold mt-0.5">{{ result.prediction.recommended_department }}</div>
            <div class="text-slate-600 text-[11px] mt-0.5">Subject to verification and referral by your duty doctor.</div>
          </div>

          <p class="text-[11px] text-slate-600 bg-slate-50 p-2.5 rounded border border-slate-200">
            {{ result.prediction.disclaimer }}
          </p>

          <router-link to="/patient/predictions" class="btn-secondary w-full text-xs">
            View All Prediction History →
          </router-link>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { AlertTriangle, Search } from 'lucide-vue-next';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const allSymptoms = ref([]);
const categories = ref([]);
const selectedCategory = ref('ALL');
const searchQuery = ref('');
const selectedFeatures = ref([]);
const additionalDescription = ref('');
const loadingSymptoms = ref(true);
const submitting = ref(false);
const errorMsg = ref('');
const result = ref(null);
const profileAge = ref(authStore.user?.patient_profile?.age ?? null);

const patientName = computed(() => authStore.user?.name || 'Patient');
const patientAgeDisplay = computed(() => (profileAge.value !== null && profileAge.value !== '' ? `${profileAge.value} years` : 'Not set (update in Profile)'));

onMounted(async () => {
  try {
    const [symRes, profRes] = await Promise.all([
      api.get('/symptoms'),
      api.get('/patient/profile'),
    ]);
    allSymptoms.value = symRes.data.symptoms || [];
    categories.value = symRes.data.categories || [];
    profileAge.value = profRes.data.profile?.age ?? null;
  } finally {
    loadingSymptoms.value = false;
  }
});

const filteredSymptoms = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return allSymptoms.value.filter((s) => {
    const matchCat = selectedCategory.value === 'ALL' || s.category === selectedCategory.value;
    const matchQ = !q || s.label.toLowerCase().includes(q) || s.feature_name.toLowerCase().includes(q) || s.category.toLowerCase().includes(q);
    return matchCat && matchQ;
  });
});

function isSelected(fname) {
  return selectedFeatures.value.includes(fname);
}

function removeSymptom(fname) {
  selectedFeatures.value = selectedFeatures.value.filter((f) => f !== fname);
}

function labelForFeature(fname) {
  const found = allSymptoms.value.find((s) => s.feature_name === fname);
  return found ? found.label : fname.replace(/_/g, ' ');
}

async function analyzeSymptoms() {
  if (selectedFeatures.value.length === 0) {
    errorMsg.value = 'Please select at least one supported symptom before analyzing.';
    return;
  }
  submitting.value = true;
  errorMsg.value = '';
  result.value = null;
  try {
    const { data } = await api.post('/predictions/analyze', {
      symptoms: selectedFeatures.value,
      additional_description: additionalDescription.value || null,
    });
    result.value = data;
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Could not analyze symptoms. Ensure the local Flask ML service is running.';
  } finally {
    submitting.value = false;
  }
}
</script>
