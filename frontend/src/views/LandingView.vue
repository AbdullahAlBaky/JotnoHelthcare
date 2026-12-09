<template>
  <div class="min-h-screen bg-[#f4f7fa] flex flex-col">
    <!-- Top Navbar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-navy-800 to-tealcare-600 flex items-center justify-center text-white font-bold">
            J
          </div>
          <div>
            <span class="font-bold text-navy-900 text-lg tracking-tight">JotnoHealthcare</span>
            <span class="hidden sm:inline-block ml-2 text-xs text-tealcare-700 font-medium bg-tealcare-50 px-2 py-0.5 rounded-full border border-tealcare-100">
              AI-Assisted Virtual Care
            </span>
          </div>
        </div>
        <div class="flex items-center gap-3">
          <template v-if="authStore.isAuthenticated">
            <router-link :to="authStore.homePathForRole()" class="btn-primary">Open Dashboard</router-link>
          </template>
          <template v-else>
            <router-link to="/login" class="btn-secondary">Sign In</router-link>
            <router-link to="/register" class="btn-primary">Get Started</router-link>
          </template>
        </div>
      </div>
    </header>

    <!-- Hero -->
    <section class="bg-gradient-to-br from-navy-900 via-navy-800 to-medical-700 text-white">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-24 grid lg:grid-cols-12 gap-10 items-center">
        <div class="lg:col-span-7 space-y-6">
          <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-medium text-tealcare-100">
            <ShieldCheck class="w-4 h-4 text-tealcare-500" />
            SE333 Capstone Project — Daffodil International University
          </div>
          <h1 class="text-4xl lg:text-5xl font-extrabold tracking-tight leading-tight">
            Healthcare, When You Need It.
          </h1>
          <p class="text-slate-200 text-lg leading-relaxed max-w-2xl">
            JotnoHealthcare delivers doctor-supervised virtual home healthcare — combining structured
            symptom assessment, local scikit-learn preliminary triage, vital-sign trend monitoring,
            and live WebRTC specialist consultations.
          </p>
          <div class="flex flex-wrap gap-3 pt-2">
            <router-link to="/register" class="btn-teal px-6 py-3 text-base">Register as Patient</router-link>
            <router-link to="/login" class="inline-flex items-center gap-2 px-6 py-3 rounded-lg bg-white text-navy-900 font-semibold text-base hover:bg-slate-100 transition">
              Sign In with Demo Accounts
            </router-link>
          </div>
          <p class="text-xs text-amber-200/90 bg-amber-500/15 border border-amber-400/30 rounded-lg p-3 max-w-xl">
            <strong>Safety Notice:</strong> JotnoHealthcare is an academic virtual healthcare prototype. All ML predictions are preliminary and non-diagnostic; every clinical decision requires review by a licensed doctor.
          </p>
        </div>

        <div class="lg:col-span-5">
          <div class="bg-white/10 backdrop-blur border border-white/15 rounded-2xl p-6 space-y-4">
            <h2 class="font-semibold text-tealcare-100 text-sm uppercase tracking-wider">Doctor-Supervised Architecture</h2>
            <div class="space-y-3 text-sm">
              <div class="p-3 rounded-xl bg-white/10 flex items-start gap-3">
                <Stethoscope class="w-5 h-5 text-tealcare-100 shrink-0 mt-0.5" />
                <div>
                  <div class="font-semibold text-white">132 Validated Clinical Symptom Features</div>
                  <div class="text-slate-300 text-xs">Strict feature mapping from trained scikit-learn model across 41 disease categories.</div>
                </div>
              </div>
              <div class="p-3 rounded-xl bg-white/10 flex items-start gap-3">
                <HeartPulse class="w-5 h-5 text-tealcare-100 shrink-0 mt-0.5" />
                <div>
                  <div class="font-semibold text-white">Home Vital Monitoring & Rule-Based Alerts</div>
                  <div class="text-slate-300 text-xs">Distinguishes patient-entered vs. doctor-verified readings with transparent threshold alerts.</div>
                </div>
              </div>
              <div class="p-3 rounded-xl bg-white/10 flex items-start gap-3">
                <Video class="w-5 h-5 text-tealcare-100 shrink-0 mt-0.5" />
                <div>
                  <div class="font-semibold text-white">Local WebRTC Video Consultations</div>
                  <div class="text-slate-300 text-xs">Zero external API dependency — local WebSocket signaling, SQLite storage, and local Flask ML.</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 5 User Roles -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 w-full">
      <div class="text-center max-w-2xl mx-auto mb-10">
        <h2 class="text-2xl font-bold text-navy-900">Five Integrated Role-Based Dashboards</h2>
        <p class="text-slate-600 text-sm mt-2">Every role operates with strict role-based access control and audit logging.</p>
      </div>
      <div class="grid md:grid-cols-3 lg:grid-cols-5 gap-4">
        <div v-for="r in roles" :key="r.title" class="card p-5 space-y-2">
          <div class="w-10 h-10 rounded-lg bg-medical-50 text-medical-600 flex items-center justify-center font-bold">
            <component :is="r.icon" class="w-5 h-5" />
          </div>
          <h3 class="font-bold text-navy-900 text-sm">{{ r.title }}</h3>
          <p class="text-xs text-slate-600 leading-relaxed">{{ r.desc }}</p>
        </div>
      </div>
    </section>

    <footer class="mt-auto bg-white border-t border-slate-200 py-6 text-center text-xs text-slate-500">
      JotnoHealthcare — SE333 Software Engineering Design Capstone Project (Fall 2026), Dept. of Software Engineering, Daffodil International University.
    </footer>
  </div>
</template>

<script setup>
import { HeartPulse, ShieldCheck, Stethoscope, User, Users, Video } from 'lucide-vue-next';
import { authStore } from '../stores/auth';

const roles = [
  { title: 'Patient', icon: User, desc: 'Virtual admission, structured symptom assessment, vitals tracking, reports, care plans, and consultations.' },
  { title: 'Caregiver', icon: Users, desc: 'Consent-authorized access to linked patient vitals, doctor-approved care plans, and reminders.' },
  { title: 'Duty Doctor', icon: Stethoscope, desc: 'Reviews admissions, verifies AI predictions, tracks alerts, authors care plans, and refers specialists.' },
  { title: 'Specialist Doctor', icon: HeartPulse, desc: 'Reviews referrals, full patient charts, conducts WebRTC video consultations, and documents follow-ups.' },
  { title: 'Administrator', icon: ShieldCheck, desc: 'Verifies doctor credentials, manages users and departments, broadcasts notices, and inspects analytics.' },
];
</script>
