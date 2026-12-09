<template>
  <div class="space-y-6">
    <!-- KPI Row -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-6 gap-4">
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Total Users</div>
        <div class="text-2xl font-bold text-navy-900 mt-1">{{ dash?.stats?.total_users ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Patients</div>
        <div class="text-2xl font-bold text-medical-600 mt-1">{{ dash?.stats?.total_patients ?? 0 }}</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Doctors</div>
        <div class="text-2xl font-bold text-tealcare-700 mt-1">
          {{ (dash?.stats?.total_duty_doctors ?? 0) + (dash?.stats?.total_specialist_doctors ?? 0) }}
        </div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Admissions</div>
        <div class="text-2xl font-bold text-navy-900 mt-1">
          {{ dash?.stats?.total_admissions ?? 0 }}
        </div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Admission Revenue</div>
        <div class="text-2xl font-bold text-emerald-700 mt-1">৳{{ Number(dash?.stats?.total_revenue_bdt || 0).toFixed(0) }}</div>
        <div class="text-[11px] text-amber-600">{{ dash?.stats?.pending_payment_verifications ?? 0 }} pending verify</div>
      </div>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Local ML Service</div>
        <div class="mt-1.5">
          <span class="badge" :class="dash?.ml_service_health?.status === 'ok' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
            {{ dash?.ml_service_health?.status === 'ok' ? 'Online (' + dash.ml_service_health.model_name + ')' : 'Offline' }}
          </span>
        </div>
      </div>
    </div>

    <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ msg }}</div>

    <!-- Charts Row -->
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900 text-sm">Users by Role</h3>
        <div class="h-56">
          <Doughnut v-if="roleChartData.labels.length" :data="roleChartData" :options="{ responsive: true, maintainAspectRatio: false }" />
        </div>
      </div>
      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900 text-sm">Platform Clinical Activity Overview</h3>
        <div class="h-56">
          <Bar :data="activityChartData" :options="{ responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }" />
        </div>
      </div>
    </div>

    <!-- Admission Payments Verification Queue (bKash / Nagad / Rocket / Upay / Card / Bank) -->
    <div class="card p-5 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="font-bold text-navy-900">Admission Payments & MFS Verification</h3>
        <span class="badge bg-amber-100 text-amber-800">{{ dash?.stats?.pending_payment_verifications ?? 0 }} pending verification</span>
      </div>
      <div v-if="!dash?.recent_payments?.length" class="text-sm text-slate-500">No admission payments recorded yet.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
            <tr>
              <th class="px-3 py-2">Receipt / Date</th>
              <th class="px-3 py-2">Patient</th>
              <th class="px-3 py-2">Method & Account</th>
              <th class="px-3 py-2">TrxID</th>
              <th class="px-3 py-2">Amount</th>
              <th class="px-3 py-2">Status</th>
              <th class="px-3 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="pay in dash.recent_payments" :key="pay.id">
              <td class="px-3 py-2.5">
                <div class="font-mono font-semibold text-navy-900">{{ pay.receipt_number }}</div>
                <div class="text-slate-400">{{ new Date(pay.created_at).toLocaleString() }}</div>
              </td>
              <td class="px-3 py-2.5">
                <div class="font-semibold text-navy-900">{{ pay.patient?.name }}</div>
                <div class="text-slate-500">Admission #{{ pay.admission_id }}</div>
              </td>
              <td class="px-3 py-2.5">
                <div class="font-bold uppercase text-navy-900">{{ pay.payment_method.replace('_', ' ') }}</div>
                <div class="text-slate-500">{{ pay.payer_account }}</div>
              </td>
              <td class="px-3 py-2.5 font-mono text-medical-700">{{ pay.transaction_id }}</td>
              <td class="px-3 py-2.5 font-bold text-navy-900">৳{{ Number(pay.amount).toFixed(0) }}</td>
              <td class="px-3 py-2.5">
                <span
                  class="badge capitalize"
                  :class="pay.status === 'paid' ? 'bg-emerald-100 text-emerald-800' : pay.status === 'pending_verification' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800'"
                >
                  {{ pay.status.replace('_', ' ') }}
                </span>
              </td>
              <td class="px-3 py-2.5 text-right space-x-1.5">
                <button v-if="pay.status !== 'paid'" @click="verifyPayment(pay.id, 'paid')" class="btn-teal text-[11px] py-1 px-2">Approve</button>
                <button v-if="pay.status === 'pending_verification'" @click="verifyPayment(pay.id, 'failed')" class="btn-danger text-[11px] py-1 px-2">Reject</button>
                <button v-if="pay.status === 'paid'" @click="verifyPayment(pay.id, 'refunded')" class="btn-secondary text-[11px] py-1 px-2">Refund</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pending Doctor Verification Queue -->
    <div class="card p-5 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="font-bold text-navy-900">Doctor Credential Verification Queue</h3>
        <span class="badge bg-amber-100 text-amber-800">{{ dash?.pending_doctors?.length || 0 }} pending</span>
      </div>
      <div v-if="!dash?.pending_doctors?.length" class="text-sm text-slate-500">No pending doctor verifications.</div>
      <div v-for="doc in dash?.pending_doctors || []" :key="doc.id" class="p-4 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div>
          <div class="font-bold text-navy-900 text-sm">{{ doc.name }} ({{ doc.role.replace('_', ' ') }})</div>
          <div class="text-slate-600 mt-0.5">
            License: <strong>{{ doc.doctor_profile?.license_number || 'N/A' }}</strong> ·
            {{ doc.doctor_profile?.qualification || 'N/A' }} ·
            Dept: {{ doc.doctor_profile?.department?.name || 'General Medicine' }}
          </div>
        </div>
        <div class="flex gap-2">
          <button @click="verifyDoctor(doc.id, 'verified')" class="btn-teal text-xs py-1.5 px-3">Verify Doctor</button>
          <button @click="verifyDoctor(doc.id, 'rejected')" class="btn-danger text-xs py-1.5 px-3">Reject</button>
        </div>
      </div>
    </div>

    <!-- User Management -->
    <div class="card p-5 space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="font-bold text-navy-900">User & Role Management</h3>
        <div class="flex gap-2">
          <input v-model="userSearch" @input="loadUsers" placeholder="Search name/email..." class="input-field w-48 py-1.5 text-xs" />
          <select v-model="roleFilter" @change="loadUsers" class="input-field w-40 py-1.5 text-xs">
            <option value="">All Roles</option>
            <option value="patient">Patient</option>
            <option value="caregiver">Caregiver</option>
            <option value="duty_doctor">Duty Doctor</option>
            <option value="specialist_doctor">Specialist</option>
            <option value="admin">Admin</option>
          </select>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
            <tr>
              <th class="px-3 py-2">User</th>
              <th class="px-3 py-2">Role</th>
              <th class="px-3 py-2">Status</th>
              <th class="px-3 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="u in users" :key="u.id">
              <td class="px-3 py-2.5">
                <div class="font-semibold text-navy-900">{{ u.name }}</div>
                <div class="text-slate-500">{{ u.email }}</div>
              </td>
              <td class="px-3 py-2.5">
                <select :value="u.role" @change="changeRole(u.id, $event.target.value)" class="input-field py-1 text-xs w-36">
                  <option value="patient">patient</option>
                  <option value="caregiver">caregiver</option>
                  <option value="duty_doctor">duty_doctor</option>
                  <option value="specialist_doctor">specialist_doctor</option>
                  <option value="admin">admin</option>
                </select>
              </td>
              <td class="px-3 py-2.5">
                <span class="badge" :class="u.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
                  {{ u.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>
              <td class="px-3 py-2.5 text-right">
                <button @click="toggleActive(u)" class="btn-secondary text-[11px] py-1 px-2.5">
                  {{ u.is_active ? 'Deactivate' : 'Activate' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Departments & System Broadcast -->
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="card p-5 space-y-4">
        <h3 class="font-bold text-navy-900">Department Management</h3>
        <form @submit.prevent="addDepartment" class="grid grid-cols-12 gap-2">
          <input v-model="deptForm.name" required placeholder="Department name" class="input-field col-span-5 text-xs" />
          <input v-model="deptForm.code" required placeholder="Code (e.g. ENT)" class="input-field col-span-4 text-xs" />
          <button type="submit" class="btn-primary col-span-3 text-xs">Add</button>
        </form>
        <div class="space-y-1.5 max-h-56 overflow-y-auto">
          <div v-for="d in departments" :key="d.id" class="p-2.5 rounded-lg border border-slate-200 flex items-center justify-between text-xs">
            <div>
              <strong class="text-navy-900">{{ d.name }}</strong>
              <span class="ml-1.5 text-slate-400">({{ d.code }})</span>
              <span class="ml-2 text-slate-500">· {{ d.doctors_count || 0 }} doctor(s)</span>
            </div>
            <button @click="deleteDepartment(d.id)" class="text-rose-600 hover:underline font-semibold">Delete</button>
          </div>
        </div>
      </div>

      <div class="card p-5 space-y-3">
        <h3 class="font-bold text-navy-900">Internal Notification Broadcast</h3>
        <form @submit.prevent="sendBroadcast" class="space-y-2.5">
          <select v-model="broadcastForm.target_role" class="input-field text-xs">
            <option value="all">All Active Users</option>
            <option value="patient">All Patients</option>
            <option value="duty_doctor">All Duty Doctors</option>
            <option value="specialist_doctor">All Specialists</option>
            <option value="caregiver">All Caregivers</option>
          </select>
          <input v-model="broadcastForm.title" required placeholder="Announcement title" class="input-field text-xs" />
          <textarea v-model="broadcastForm.message" required rows="3" placeholder="Internal notification message..." class="input-field text-xs"></textarea>
          <button type="submit" class="btn-teal w-full text-xs">Send Internal Broadcast</button>
        </form>
      </div>
    </div>

    <!-- Audit Logs -->
    <div class="card p-5 space-y-3">
      <h3 class="font-bold text-navy-900">Recent Security & Clinical Audit Logs</h3>
      <div class="overflow-x-auto max-h-64">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
            <tr>
              <th class="px-3 py-2">Timestamp</th>
              <th class="px-3 py-2">Actor</th>
              <th class="px-3 py-2">Action</th>
              <th class="px-3 py-2">Resource</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="log in dash?.recent_audit_logs || []" :key="log.id">
              <td class="px-3 py-2 text-slate-500">{{ new Date(log.created_at).toLocaleString() }}</td>
              <td class="px-3 py-2 font-medium text-navy-900">{{ log.user?.name || 'Anonymous' }}</td>
              <td class="px-3 py-2 font-mono text-[11px] text-medical-700">{{ log.action }}</td>
              <td class="px-3 py-2 text-slate-600">{{ log.resource_type || '—' }} {{ log.resource_id ? '#' + log.resource_id : '' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Bar, Doughnut } from 'vue-chartjs';
import {
  ArcElement,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  Tooltip,
} from 'chart.js';
import api from '../../services/api';

ChartJS.register(ArcElement, BarElement, CategoryScale, LinearScale, Tooltip, Legend);

const dash = ref(null);
const users = ref([]);
const departments = ref([]);
const userSearch = ref('');
const roleFilter = ref('');
const msg = ref('');

const deptForm = reactive({ name: '', code: '' });
const broadcastForm = reactive({ target_role: 'all', title: '', message: '', priority: 'normal' });

async function loadAll() {
  const [dRes, depRes] = await Promise.all([api.get('/admin/dashboard'), api.get('/departments')]);
  dash.value = dRes.data;
  departments.value = depRes.data.departments || [];
  await loadUsers();
}

async function loadUsers() {
  const { data } = await api.get('/admin/users', { params: { search: userSearch.value, role: roleFilter.value } });
  users.value = data.users || [];
}

onMounted(loadAll);

const roleChartData = computed(() => {
  const map = dash.value?.charts?.users_by_role || {};
  return {
    labels: Object.keys(map).map((r) => r.replace('_', ' ')),
    datasets: [{ data: Object.values(map), backgroundColor: ['#1d4ed8', '#0d9488', '#0f2942', '#f59e0b', '#6366f1'] }],
  };
});

const activityChartData = computed(() => {
  const s = dash.value?.stats || {};
  return {
    labels: ['Admissions', 'Predictions', 'Observations', 'Reports', 'Consultations'],
    datasets: [{
      label: 'Total Records',
      data: [s.total_admissions || 0, s.total_predictions || 0, s.total_observations || 0, s.total_reports || 0, s.total_consultations || 0],
      backgroundColor: '#1d4ed8',
      borderRadius: 6,
    }],
  };
});

async function verifyDoctor(userId, verification_status) {
  await api.patch(`/admin/doctors/${userId}/verify`, { verification_status });
  msg.value = `Doctor verification updated to ${verification_status}.`;
  await loadAll();
}

async function verifyPayment(paymentId, status) {
  await api.patch(`/admin/payments/${paymentId}/verify`, { status });
  msg.value = `Payment #${paymentId} marked as ${status}.`;
  await loadAll();
}

async function changeRole(id, role) {
  await api.patch(`/admin/users/${id}`, { role });
  msg.value = 'User role updated.';
  await loadAll();
}

async function toggleActive(u) {
  await api.patch(`/admin/users/${u.id}`, { is_active: !u.is_active });
  msg.value = `User ${u.name} ${u.is_active ? 'deactivated' : 'activated'}.`;
  await loadAll();
}

async function addDepartment() {
  await api.post('/admin/departments', deptForm);
  deptForm.name = '';
  deptForm.code = '';
  msg.value = 'Department added.';
  await loadAll();
}

async function deleteDepartment(id) {
  await api.delete(`/admin/departments/${id}`);
  msg.value = 'Department deleted.';
  await loadAll();
}

async function sendBroadcast() {
  const { data } = await api.post('/admin/broadcast', broadcastForm);
  broadcastForm.title = '';
  broadcastForm.message = '';
  msg.value = data.message;
}
</script>
