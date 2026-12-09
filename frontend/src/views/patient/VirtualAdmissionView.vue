<template>
  <div class="space-y-6">
    <!-- Fee Schedule Banner -->
    <div class="card p-4 bg-gradient-to-r from-navy-900 to-medical-700 text-white flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <div class="text-xs uppercase tracking-wider text-tealcare-100 font-semibold">Virtual Admission & Local Billing</div>
        <h2 class="text-lg font-bold mt-0.5">Pay Seamlessly via bKash, Nagad, Rocket, Upay, Card, or Bank Transfer</h2>
        <p class="text-xs text-slate-200 mt-0.5">100% local academic billing & sandbox engine — no external paid gateway APIs required.</p>
      </div>
      <div class="flex flex-wrap gap-2 text-xs">
        <div class="px-3 py-1.5 rounded-lg bg-white/15">Normal: <strong>৳{{ feeSchedule.normal }}</strong></div>
        <div class="px-3 py-1.5 rounded-lg bg-white/15">Priority: <strong>৳{{ feeSchedule.priority }}</strong></div>
        <div class="px-3 py-1.5 rounded-lg bg-white/15">Urgent: <strong>৳{{ feeSchedule.urgent }}</strong></div>
      </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
      <!-- Submission Form -->
      <div class="lg:col-span-6 card p-6 space-y-4">
        <div>
          <h2 class="text-lg font-bold text-navy-900">Online Virtual Admission</h2>
          <p class="text-xs text-slate-500 mt-0.5">
            Submit your current health complaints and complete admission payment using your preferred method.
          </p>
        </div>

        <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ msg }}</div>
        <div v-if="err" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">{{ err }}</div>

        <form @submit.prevent="submitAdmission" class="space-y-4">
          <div>
            <label class="label-field">Current Health Complaints *</label>
            <textarea v-model="form.chief_complaint" required rows="3" class="input-field" placeholder="Describe your main health issue..."></textarea>
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label class="label-field">Duration of Complaints</label>
              <input v-model="form.complaint_duration" type="text" class="input-field" placeholder="e.g. 3 days" />
            </div>
            <div>
              <label class="label-field">Admission Package & Fee</label>
              <select v-model="form.priority" class="input-field">
                <option value="normal">Normal Admission — ৳{{ feeSchedule.normal }}</option>
                <option value="priority">Priority Admission — ৳{{ feeSchedule.priority }}</option>
                <option value="urgent">Urgent Attention — ৳{{ feeSchedule.urgent }}</option>
              </select>
            </div>
          </div>
          <div>
            <label class="label-field">Current Medications</label>
            <textarea v-model="form.current_medications" rows="2" class="input-field" placeholder="List any current prescribed medications..."></textarea>
          </div>
          <div>
            <label class="label-field">Relevant Medical History Summary</label>
            <textarea v-model="form.medical_history_summary" rows="2" class="input-field" placeholder="Chronic conditions, past illnesses, allergies..."></textarea>
          </div>
          <div>
            <label class="label-field">Attach Relevant Medical Report (Optional PDF/Image)</label>
            <input type="file" @change="onFile" accept=".pdf,.jpg,.jpeg,.png,.webp" class="input-field text-xs" />
          </div>

          <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between text-sm">
            <span class="text-slate-600 font-medium">Admission Fee Payable:</span>
            <span class="text-lg font-extrabold text-navy-900">৳{{ selectedFee }} BDT</span>
          </div>

          <button type="submit" :disabled="submitting" class="btn-primary w-full py-3">
            {{ submitting ? 'Submitting Admission...' : `Submit & Proceed to Payment (৳${selectedFee})` }}
          </button>
        </form>
      </div>

      <!-- Admission History + Payment Controls -->
      <div class="lg:col-span-6 card p-6 space-y-4">
        <h3 class="text-lg font-bold text-navy-900">Your Virtual Admissions & Payments</h3>
        <div v-if="admissions.length === 0" class="text-sm text-slate-500 py-8 text-center">
          No virtual admissions submitted yet.
        </div>
        <div v-for="a in admissions" :key="a.id" class="p-4 rounded-xl border border-slate-200 space-y-3">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <div>
              <span class="font-bold text-navy-900 text-sm">Admission #{{ a.id }}</span>
              <span class="ml-2 text-xs font-bold text-navy-700">৳{{ Number(a.admission_fee || 500).toFixed(0) }}</span>
            </div>
            <div class="flex gap-1.5 flex-wrap">
              <span class="badge capitalize" :class="a.priority === 'urgent' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700'">{{ a.priority }}</span>
              <span class="badge capitalize" :class="statusClass(a.status)">{{ a.status.replace('_', ' ') }}</span>
              <span class="badge capitalize" :class="paymentBadgeClass(a.payment_status)">
                {{ paymentLabel(a.payment_status) }}
              </span>
            </div>
          </div>

          <p class="text-sm text-slate-700">{{ a.chief_complaint }}</p>

          <div class="text-xs text-slate-500">
            Duration: {{ a.complaint_duration || 'N/A' }} · Duty Doctor: <strong>{{ a.assigned_duty_doctor?.name || 'Pending' }}</strong>
          </div>

          <!-- Latest Payment Info -->
          <div v-if="a.latest_payment" class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs flex flex-wrap items-center justify-between gap-2">
            <div>
              <span class="font-bold uppercase text-navy-900">{{ methodLabel(a.latest_payment.payment_method) }}</span>
              · TrxID: <span class="font-mono font-semibold">{{ a.latest_payment.transaction_id }}</span>
              <div class="text-[11px] text-slate-500">Receipt: {{ a.latest_payment.receipt_number }} · Account: {{ a.latest_payment.payer_account }}</div>
            </div>
            <button @click="openReceipt(a)" class="btn-secondary text-xs py-1 px-2.5">View Receipt</button>
          </div>

          <!-- Pay Now Button for Unpaid / Failed Admissions -->
          <div v-if="!a.payment_status || a.payment_status === 'unpaid' || a.payment_status === 'failed'" class="pt-1">
            <button @click="openPaymentModal(a)" class="btn-teal w-full text-xs py-2">
              Pay Admission Fee (৳{{ Number(a.admission_fee || 500).toFixed(0) }}) — bKash / Nagad / Rocket / Card
            </button>
          </div>

          <div v-if="a.review_notes" class="p-2.5 rounded-lg bg-tealcare-50 border border-tealcare-200 text-xs text-tealcare-900">
            <strong>Duty Doctor Review:</strong> {{ a.review_notes }}
          </div>
          <div class="text-[11px] text-slate-400">Submitted: {{ new Date(a.created_at).toLocaleString() }}</div>
        </div>
      </div>
    </div>

    <!-- Payment Checkout Modal -->
    <div v-if="payingAdmission" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-white rounded-2xl shadow-2xl max-w-xl w-full overflow-hidden my-8">
        <div class="bg-navy-900 text-white px-6 py-4 flex items-center justify-between">
          <div>
            <div class="text-xs text-tealcare-100 uppercase font-semibold">Admission Fee Checkout</div>
            <h3 class="text-lg font-bold">Admission #{{ payingAdmission.id }} — ৳{{ Number(payingAdmission.admission_fee || 500).toFixed(0) }} BDT</h3>
          </div>
          <button @click="closePaymentModal" class="text-slate-300 hover:text-white text-xl leading-none">×</button>
        </div>

        <form @submit.prevent="submitPayment" class="p-6 space-y-5">
          <div v-if="payErr" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs">{{ payErr }}</div>

          <!-- Select Payment Method -->
          <div>
            <label class="label-field">Choose Payment Method</label>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
              <button
                v-for="m in paymentMethods"
                :key="m.code"
                type="button"
                @click="payForm.payment_method = m.code"
                class="p-3 rounded-xl border-2 text-left transition"
                :class="payForm.payment_method === m.code ? 'border-medical-600 bg-medical-50/70 shadow-sm' : 'border-slate-200 hover:border-slate-300 bg-white'"
              >
                <div class="flex items-center gap-2">
                  <span class="w-3 h-3 rounded-full shrink-0" :style="{ backgroundColor: methodColor(m.code) }"></span>
                  <span class="font-bold text-xs text-navy-900">{{ m.name }}</span>
                </div>
                <div class="text-[10px] text-slate-500 mt-1 truncate">{{ m.category }}</div>
              </button>
            </div>
          </div>

          <!-- Selected Method Instructions -->
          <div v-if="activeMethodInfo" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
            <div class="flex items-center justify-between">
              <span class="font-bold text-navy-900">{{ activeMethodInfo.name }} Merchant / Account:</span>
              <span class="font-mono font-bold text-medical-700">{{ activeMethodInfo.merchant_number }}</span>
            </div>
            <p class="text-slate-600">{{ activeMethodInfo.instructions }}</p>
          </div>

          <!-- Payment Mode Toggle -->
          <div>
            <label class="label-field">Checkout Verification Mode</label>
            <div class="grid grid-cols-2 gap-2.5">
              <button
                type="button"
                @click="payForm.payment_mode = 'local_sandbox'"
                class="p-2.5 rounded-lg border text-xs font-semibold transition text-left"
                :class="payForm.payment_mode === 'local_sandbox' ? 'border-tealcare-600 bg-tealcare-50 text-tealcare-900' : 'border-slate-200 text-slate-600'"
              >
                <div>Instant Local Sandbox</div>
                <div class="text-[10px] font-normal text-slate-500 mt-0.5">Auto-generates TrxID & instant receipt</div>
              </button>
              <button
                type="button"
                @click="payForm.payment_mode = 'manual_trx'"
                class="p-2.5 rounded-lg border text-xs font-semibold transition text-left"
                :class="payForm.payment_mode === 'manual_trx' ? 'border-medical-600 bg-medical-50 text-medical-900' : 'border-slate-200 text-slate-600'"
              >
                <div>Manual TrxID Transfer</div>
                <div class="text-[10px] font-normal text-slate-500 mt-0.5">Submit TrxID for Admin verification</div>
              </button>
            </div>
          </div>

          <!-- Dynamic Account / Wallet Input -->
          <div class="grid sm:grid-cols-2 gap-3">
            <div :class="payForm.payment_mode === 'manual_trx' ? '' : 'sm:col-span-2'">
              <label class="label-field">{{ accountFieldLabel }} *</label>
              <input
                v-model="payForm.payer_account"
                required
                class="input-field"
                :placeholder="accountPlaceholder"
              />
            </div>
            <div v-if="payForm.payment_mode === 'manual_trx'">
              <label class="label-field">Transaction ID (TrxID / Ref) *</label>
              <input
                v-model="payForm.transaction_id"
                required
                class="input-field font-mono uppercase"
                placeholder="e.g. 9K4M8P2X1Q"
              />
            </div>
          </div>

          <div v-if="payForm.payment_method === 'card'" class="text-[11px] text-slate-500 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
            <strong>Security Notice:</strong> This is a local sandbox card checkout. Only the last 4 digits are stored; never enter real sensitive banking PINs or CVVs.
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" @click="closePaymentModal" class="btn-secondary">Cancel</button>
            <button type="submit" :disabled="processingPay" class="btn-teal px-5">
              {{ processingPay ? 'Processing...' : `Confirm Payment (৳${Number(payingAdmission.admission_fee || 500).toFixed(0)})` }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Printable Payment Receipt Modal -->
    <div v-if="receiptAdmission?.latest_payment" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
          <div>
            <div class="font-extrabold text-navy-900 text-lg">JotnoHealthcare</div>
            <div class="text-xs text-slate-500">Virtual Admission Payment Receipt</div>
          </div>
          <span class="badge capitalize" :class="paymentBadgeClass(receiptAdmission.latest_payment.status)">
            {{ paymentLabel(receiptAdmission.latest_payment.status) }}
          </span>
        </div>

        <div class="space-y-2 text-xs">
          <div class="flex justify-between"><span class="text-slate-500">Receipt No:</span><strong class="font-mono text-navy-900">{{ receiptAdmission.latest_payment.receipt_number }}</strong></div>
          <div class="flex justify-between"><span class="text-slate-500">Admission ID:</span><strong class="text-navy-900">#{{ receiptAdmission.id }}</strong></div>
          <div class="flex justify-between"><span class="text-slate-500">Payment Method:</span><strong class="uppercase text-navy-900">{{ methodLabel(receiptAdmission.latest_payment.payment_method) }}</strong></div>
          <div class="flex justify-between"><span class="text-slate-500">Payer Account:</span><strong class="text-navy-900">{{ receiptAdmission.latest_payment.payer_account }}</strong></div>
          <div class="flex justify-between"><span class="text-slate-500">Transaction ID:</span><strong class="font-mono text-medical-700">{{ receiptAdmission.latest_payment.transaction_id }}</strong></div>
          <div class="flex justify-between"><span class="text-slate-500">Date:</span><span class="text-slate-700">{{ new Date(receiptAdmission.latest_payment.created_at).toLocaleString() }}</span></div>
          <div class="flex justify-between pt-2 border-t border-slate-200 text-base">
            <span class="font-bold text-navy-900">Amount:</span>
            <strong class="text-tealcare-700">৳{{ Number(receiptAdmission.latest_payment.amount).toFixed(2) }} BDT</strong>
          </div>
        </div>

        <p class="text-[11px] text-slate-500 bg-slate-50 p-2.5 rounded border border-slate-200">
          Processed via JotnoHealthcare Local Academic Billing System (SE333 Capstone Prototype).
        </p>

        <div class="flex justify-end gap-2">
          <button @click="printReceipt" class="btn-secondary text-xs">Print Receipt</button>
          <button @click="receiptAdmission = null" class="btn-primary text-xs">Close</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../services/api';

const admissions = ref([]);
const feeSchedule = ref({ normal: 500, priority: 800, urgent: 1200 });
const paymentMethods = ref([]);
const submitting = ref(false);
const msg = ref('');
const err = ref('');
const reportFile = ref(null);

const payingAdmission = ref(null);
const receiptAdmission = ref(null);
const processingPay = ref(false);
const payErr = ref('');

const form = reactive({
  chief_complaint: '',
  complaint_duration: '',
  priority: 'normal',
  current_medications: '',
  medical_history_summary: '',
});

const payForm = reactive({
  payment_method: 'bkash',
  payment_mode: 'local_sandbox',
  payer_account: '',
  transaction_id: '',
});

const selectedFee = computed(() => feeSchedule.value[form.priority] || 500);
const activeMethodInfo = computed(() => paymentMethods.value.find((m) => m.code === payForm.payment_method));

const accountFieldLabel = computed(() => {
  if (['bkash', 'nagad', 'rocket', 'upay'].includes(payForm.payment_method)) {
    return `${methodLabel(payForm.payment_method)} Mobile Number (11 digits)`;
  }
  if (payForm.payment_method === 'card') return 'Card Number (Last 4 digits stored only)';
  return 'Bank Name & Account / Sender Name';
});

const accountPlaceholder = computed(() => {
  if (['bkash', 'nagad', 'rocket', 'upay'].includes(payForm.payment_method)) return '017XXXXXXXX';
  if (payForm.payment_method === 'card') return '4242 4242 4242 4242';
  return 'e.g. DBBL — A/C 101-XXXX';
});

async function load() {
  const [admRes, cfgRes] = await Promise.all([api.get('/admissions'), api.get('/payments/config')]);
  admissions.value = admRes.data.admissions || [];
  if (cfgRes.data.fee_schedule) feeSchedule.value = cfgRes.data.fee_schedule;
  paymentMethods.value = cfgRes.data.methods || [];
}

onMounted(load);

function onFile(e) {
  reportFile.value = e.target.files[0] || null;
}

async function submitAdmission() {
  submitting.value = true;
  msg.value = '';
  err.value = '';
  try {
    const { data } = await api.post('/admissions', form);
    if (reportFile.value && data.admission?.id) {
      const fd = new FormData();
      fd.append('title', `Admission #${data.admission.id} Attachment`);
      fd.append('report_type', 'admission_report');
      fd.append('admission_id', data.admission.id);
      fd.append('file', reportFile.value);
      await api.post('/reports', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    }
    msg.value = 'Virtual admission submitted! Complete your admission fee payment below.';
    form.chief_complaint = '';
    form.complaint_duration = '';
    form.current_medications = '';
    form.medical_history_summary = '';
    reportFile.value = null;
    await load();
    // Immediately open payment checkout modal for the newly created admission
    if (data.admission) {
      openPaymentModal(data.admission);
    }
  } catch (e) {
    err.value = e.response?.data?.message || 'Submission failed.';
  } finally {
    submitting.value = false;
  }
}

function openPaymentModal(adm) {
  payingAdmission.value = adm;
  payErr.value = '';
  payForm.payment_method = 'bkash';
  payForm.payment_mode = 'local_sandbox';
  payForm.payer_account = '';
  payForm.transaction_id = '';
}

function closePaymentModal() {
  payingAdmission.value = null;
  payErr.value = '';
}

async function submitPayment() {
  if (!payingAdmission.value) return;
  processingPay.value = true;
  payErr.value = '';
  try {
    const { data } = await api.post(`/admissions/${payingAdmission.value.id}/pay`, {
      payment_method: payForm.payment_method,
      payment_mode: payForm.payment_mode,
      payer_account: payForm.payer_account,
      transaction_id: payForm.payment_mode === 'manual_trx' ? payForm.transaction_id : null,
    });
    msg.value = data.message;
    const paidAdm = data.admission;
    payingAdmission.value = null;
    await load();
    if (paidAdm?.latest_payment) {
      receiptAdmission.value = paidAdm;
    }
  } catch (e) {
    payErr.value = e.response?.data?.message || 'Payment could not be processed. Please verify your details.';
  } finally {
    processingPay.value = false;
  }
}

function openReceipt(adm) {
  receiptAdmission.value = adm;
}

function printReceipt() {
  window.print();
}

function methodColor(code) {
  const colors = { bkash: '#E2136E', nagad: '#F15A24', rocket: '#8C3494', upay: '#0072BC', card: '#1D4ED8', bank_transfer: '#0F2942' };
  return colors[code] || '#1D4ED8';
}

function methodLabel(code) {
  const labels = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', upay: 'Upay', card: 'Card', bank_transfer: 'Bank Transfer' };
  return labels[code] || code;
}

function paymentLabel(st) {
  if (!st || st === 'unpaid') return 'Unpaid';
  if (st === 'pending_verification') return 'Pending Verification';
  if (st === 'paid') return 'Paid';
  if (st === 'refunded') return 'Refunded';
  return 'Payment Failed';
}

function paymentBadgeClass(st) {
  if (st === 'paid') return 'bg-emerald-100 text-emerald-800';
  if (st === 'pending_verification') return 'bg-amber-100 text-amber-800';
  if (st === 'refunded') return 'bg-purple-100 text-purple-800';
  return 'bg-rose-100 text-rose-800';
}

function statusClass(s) {
  if (s === 'admitted') return 'bg-emerald-100 text-emerald-800';
  if (s === 'under_review') return 'bg-medical-100 text-medical-700';
  if (s === 'rejected') return 'bg-rose-100 text-rose-800';
  return 'bg-amber-100 text-amber-800';
}
</script>
