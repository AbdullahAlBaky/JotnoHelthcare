<template>
  <div class="min-h-screen flex bg-[#f4f7fa]">
    <!-- Sidebar -->
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-40 w-64 bg-navy-900 text-slate-200 flex flex-col transition-transform duration-200 lg:static lg:translate-x-0',
        sidebarOpen ? 'translate-x-0' : '-translate-x-full',
      ]"
    >
      <div class="px-5 py-5 border-b border-white/10 flex items-center justify-between">
        <router-link :to="authStore.homePathForRole()" class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-medical-500 to-tealcare-500 flex items-center justify-center text-white font-bold shadow">
            J
          </div>
          <div>
            <div class="font-bold text-white leading-tight tracking-tight">JotnoHealthcare</div>
            <div class="text-[11px] text-tealcare-100/80">Virtual Care Platform</div>
          </div>
        </router-link>
        <button class="lg:hidden text-slate-400 hover:text-white" @click="sidebarOpen = false">✕</button>
      </div>

      <!-- Role badge -->
      <div class="px-5 py-3 border-b border-white/10 bg-navy-800/60">
        <div class="text-xs text-slate-400">Signed in as</div>
        <div class="text-sm font-semibold text-white truncate">{{ authStore.user?.name }}</div>
        <span class="inline-block mt-1 px-2 py-0.5 text-[11px] font-semibold rounded bg-tealcare-600/30 text-tealcare-100 border border-tealcare-500/30 uppercase tracking-wide">
          {{ formatRole(authStore.user?.role) }}
        </span>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
        <router-link
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          @click="sidebarOpen = false"
          class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition"
          :class="$route.path === item.to ? 'bg-medical-600 text-white shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white'"
        >
          <component :is="item.icon" class="w-4 h-4 shrink-0" />
          <span class="truncate">{{ item.label }}</span>
          <span
            v-if="item.badge && item.badge > 0"
            class="ml-auto px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white"
          >
            {{ item.badge }}
          </span>
        </router-link>
      </nav>

      <!-- Safety reminder & Logout -->
      <div class="p-4 border-t border-white/10 space-y-3">
        <div class="p-2.5 rounded-lg bg-amber-500/10 border border-amber-400/25 text-[11px] text-amber-200 leading-relaxed">
          <strong class="block text-amber-100 mb-0.5">Doctor-Supervised AI</strong>
          AI results are preliminary and non-diagnostic. Always follow licensed physician guidance.
        </div>
        <button
          @click="handleLogout"
          class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-white/10 hover:bg-rose-600 text-sm font-medium text-white transition"
        >
          <LogOut class="w-4 h-4" />
          Sign Out
        </button>
      </div>
    </aside>

    <!-- Backdrop for mobile -->
    <div v-if="sidebarOpen" class="fixed inset-0 bg-slate-900/50 z-30 lg:hidden" @click="sidebarOpen = false"></div>

    <!-- Main area -->
    <div class="flex-1 flex flex-col min-w-0">
      <header class="sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-slate-200 px-4 lg:px-8 h-16 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <button
            class="lg:hidden p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
            @click="sidebarOpen = true"
          >
            <Menu class="w-5 h-5" />
          </button>
          <div>
            <h1 class="text-base lg:text-lg font-bold text-navy-900 leading-tight">{{ pageTitle }}</h1>
            <p class="text-xs text-slate-500 hidden sm:block">Healthcare, When You Need It. — Doctor-Supervised Home Care</p>
          </div>
        </div>
        <div class="flex items-center gap-3">
          <router-link
            to="/notifications"
            class="relative p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
            title="Notifications"
          >
            <Bell class="w-5 h-5" />
            <span
              v-if="authStore.unreadNotifications > 0"
              class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center"
            >
              {{ authStore.unreadNotifications > 9 ? '9+' : authStore.unreadNotifications }}
            </span>
          </router-link>
          <router-link
            to="/settings"
            class="p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
            title="Account Settings"
          >
            <Settings class="w-5 h-5" />
          </router-link>
        </div>
      </header>

      <main class="flex-1 p-4 lg:p-8 max-w-7xl w-full mx-auto">
        <router-view />
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  Activity,
  Bell,
  ClipboardList,
  FileText,
  HeartPulse,
  LayoutDashboard,
  LogOut,
  Menu,
  Settings,
  ShieldCheck,
  Stethoscope,
  User,
  Users,
  Video,
} from 'lucide-vue-next';
import { authStore } from '../stores/auth';

const router = useRouter();
const route = useRoute();
const sidebarOpen = ref(false);

onMounted(() => {
  authStore.refreshMe();
});

const roleNav = {
  patient: [
    { label: 'Dashboard', to: '/patient/dashboard', icon: LayoutDashboard },
    { label: 'Symptom Assessment', to: '/patient/symptoms', icon: Stethoscope },
    { label: 'Prediction Results', to: '/patient/predictions', icon: Activity },
    { label: 'Virtual Admission', to: '/patient/admission', icon: ClipboardList },
    { label: 'Health Monitoring', to: '/patient/monitoring', icon: HeartPulse },
    { label: 'Medical Reports', to: '/patient/reports', icon: FileText },
    { label: 'Consultations', to: '/consultations', icon: Video },
    { label: 'My Profile & Caregivers', to: '/patient/profile', icon: User },
  ],
  duty_doctor: [
    { label: 'Duty Doctor Dashboard', to: '/doctor/dashboard', icon: LayoutDashboard },
    { label: 'Video Consultations', to: '/consultations', icon: Video },
  ],
  specialist_doctor: [
    { label: 'Specialist Dashboard', to: '/specialist/dashboard', icon: Stethoscope },
    { label: 'Video Consultations', to: '/consultations', icon: Video },
  ],
  caregiver: [
    { label: 'Caregiver Dashboard', to: '/caregiver/dashboard', icon: Users },
    { label: 'Consultations', to: '/consultations', icon: Video },
  ],
  admin: [
    { label: 'Admin Analytics', to: '/admin/dashboard', icon: ShieldCheck },
    { label: 'Doctor Queue View', to: '/doctor/dashboard', icon: Stethoscope },
    { label: 'All Consultations', to: '/consultations', icon: Video },
  ],
};

const navItems = computed(() => {
  const base = roleNav[authStore.user?.role] || [];
  return [
    ...base,
    { label: 'Notifications', to: '/notifications', icon: Bell, badge: authStore.unreadNotifications },
    { label: 'Settings', to: '/settings', icon: Settings },
  ];
});

const pageTitle = computed(() => {
  const match = navItems.value.find((i) => i.to === route.path);
  if (match) return match.label;
  if (route.path.startsWith('/doctor/patients/')) return 'Patient Clinical Chart';
  if (route.path.startsWith('/consultations/')) return 'WebRTC Video Consultation Room';
  return 'JotnoHealthcare';
});

function formatRole(role) {
  return (role || '').replace('_', ' ');
}

async function handleLogout() {
  await authStore.logout();
  router.push('/login');
}
</script>
