<template>
  <div class="card p-6 space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-2">
      <div>
        <h2 class="text-lg font-bold text-navy-900">Internal Notifications</h2>
        <p class="text-xs text-slate-500">{{ unreadCount }} unread notification(s)</p>
      </div>
      <button v-if="unreadCount > 0" @click="markAll" class="btn-secondary text-xs">Mark All as Read</button>
    </div>

    <div v-if="!notifications.length" class="text-sm text-slate-500 py-8 text-center">No notifications yet.</div>
    <div v-for="n in notifications" :key="n.id"
         class="p-4 rounded-xl border transition flex items-start justify-between gap-4"
         :class="n.read_at ? 'bg-white border-slate-200' : 'bg-medical-50/60 border-medical-200'">
      <div class="space-y-1">
        <div class="flex items-center gap-2">
          <span class="font-bold text-sm text-navy-900">{{ n.title }}</span>
          <span v-if="!n.read_at" class="badge bg-medical-600 text-white text-[10px]">New</span>
          <span v-if="n.priority === 'urgent'" class="badge bg-rose-100 text-rose-800">Urgent</span>
        </div>
        <p class="text-xs text-slate-700">{{ n.message }}</p>
        <div class="text-[11px] text-slate-400">{{ new Date(n.created_at).toLocaleString() }}</div>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <router-link v-if="n.action_url" :to="n.action_url" class="btn-secondary text-xs py-1 px-2.5">Open</router-link>
        <button v-if="!n.read_at" @click="markOne(n.id)" class="text-xs text-medical-600 font-semibold hover:underline">Mark Read</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const notifications = ref([]);
const unreadCount = ref(0);

async function load() {
  const { data } = await api.get('/notifications');
  notifications.value = data.notifications || [];
  unreadCount.value = data.unread_count || 0;
  authStore.unreadNotifications = unreadCount.value;
}

onMounted(load);

async function markOne(id) {
  await api.patch(`/notifications/${id}/read`);
  await load();
}

async function markAll() {
  await api.post('/notifications/read-all');
  await load();
}
</script>
