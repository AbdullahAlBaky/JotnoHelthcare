<template>
  <div class="grid lg:grid-cols-12 gap-6">
    <!-- Upload Form -->
    <div class="lg:col-span-5 card p-6 space-y-4">
      <h2 class="text-lg font-bold text-navy-900">Upload Medical Report</h2>
      <p class="text-xs text-slate-500">
        Supported formats: PDF, JPG, PNG, WEBP (max 10 MB). Stored securely in private storage accessible only to you and your authorized doctors.
      </p>

      <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">{{ msg }}</div>
      <div v-if="err" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs">{{ err }}</div>

      <form @submit.prevent="uploadReport" class="space-y-3">
        <div>
          <label class="label-field">Report Title *</label>
          <input v-model="form.title" required class="input-field" placeholder="e.g. Complete Blood Count (CBC)" />
        </div>
        <div>
          <label class="label-field">Report Category</label>
          <select v-model="form.report_type" class="input-field">
            <option value="lab_report">Laboratory Report</option>
            <option value="imaging">Radiology / Imaging</option>
            <option value="prescription">Previous Prescription</option>
            <option value="discharge_summary">Discharge Summary</option>
            <option value="other">Other Clinical Document</option>
          </select>
        </div>
        <div>
          <label class="label-field">File (PDF or Image) *</label>
          <input ref="fileInput" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp" @change="onFile" class="input-field text-xs" />
        </div>
        <div>
          <label class="label-field">Notes</label>
          <textarea v-model="form.notes" rows="2" class="input-field" placeholder="Optional context for your physician..."></textarea>
        </div>
        <button type="submit" :disabled="uploading" class="btn-primary w-full">
          {{ uploading ? 'Uploading Securely...' : 'Upload Medical Report' }}
        </button>
      </form>
    </div>

    <!-- Reports List -->
    <div class="lg:col-span-7 card p-6 space-y-4">
      <h3 class="text-lg font-bold text-navy-900">Uploaded Medical Reports</h3>
      <div v-if="reports.length === 0" class="text-sm text-slate-500 py-8 text-center">No medical reports uploaded yet.</div>
      <div v-for="r in reports" :key="r.id" class="p-4 rounded-xl border border-slate-200 space-y-2">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="font-bold text-navy-900 text-sm">{{ r.title }}</div>
            <div class="text-xs text-slate-500">
              {{ r.original_filename }} · {{ (r.file_size / 1024).toFixed(1) }} KB · {{ new Date(r.created_at).toLocaleString() }}
            </div>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <span class="badge" :class="r.doctor_reviewed ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
              {{ r.doctor_reviewed ? 'Doctor Reviewed' : 'Awaiting Review' }}
            </span>
            <button @click="downloadReport(r)" class="btn-secondary text-xs py-1 px-2.5">Download</button>
          </div>
        </div>
        <div v-if="r.extracted_text" class="p-2.5 rounded bg-slate-50 border border-slate-200 text-xs text-slate-600">
          <div class="font-semibold text-[11px] uppercase text-slate-500 mb-1">Local PDF Text Preview (Automated Extraction — NOT Medical Interpretation)</div>
          <pre class="whitespace-pre-wrap font-sans max-h-28 overflow-y-auto">{{ r.extracted_text }}</pre>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../services/api';

const reports = ref([]);
const uploading = ref(false);
const msg = ref('');
const err = ref('');
const selectedFile = ref(null);
const fileInput = ref(null);

const form = reactive({
  title: '',
  report_type: 'lab_report',
  notes: '',
});

async function load() {
  const { data } = await api.get('/reports');
  reports.value = data.reports || [];
}

onMounted(load);

function onFile(e) {
  selectedFile.value = e.target.files[0] || null;
}

async function uploadReport() {
  if (!selectedFile.value) return;
  uploading.value = true;
  msg.value = '';
  err.value = '';
  try {
    const fd = new FormData();
    fd.append('title', form.title);
    fd.append('report_type', form.report_type);
    fd.append('notes', form.notes);
    fd.append('file', selectedFile.value);
    await api.post('/reports', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    msg.value = 'Medical report uploaded securely.';
    form.title = '';
    form.notes = '';
    selectedFile.value = null;
    if (fileInput.value) fileInput.value.value = '';
    await load();
  } catch (e) {
    err.value = e.response?.data?.message || 'Upload failed. Check file type and size.';
  } finally {
    uploading.value = false;
  }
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
