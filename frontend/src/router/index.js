import { createRouter, createWebHistory } from 'vue-router';
import { authStore } from '../stores/auth';

import LandingView from '../views/LandingView.vue';
import LoginView from '../views/LoginView.vue';
import RegisterView from '../views/RegisterView.vue';
import AppLayout from '../components/AppLayout.vue';

import PatientDashboardView from '../views/patient/PatientDashboardView.vue';
import PatientProfileView from '../views/patient/PatientProfileView.vue';
import VirtualAdmissionView from '../views/patient/VirtualAdmissionView.vue';
import SymptomAssessmentView from '../views/patient/SymptomAssessmentView.vue';
import PredictionResultsView from '../views/patient/PredictionResultsView.vue';
import HealthMonitoringView from '../views/patient/HealthMonitoringView.vue';
import MedicalReportsView from '../views/patient/MedicalReportsView.vue';

import DutyDoctorDashboardView from '../views/doctor/DutyDoctorDashboardView.vue';
import DoctorPatientChartView from '../views/doctor/DoctorPatientChartView.vue';
import SpecialistDashboardView from '../views/specialist/SpecialistDashboardView.vue';
import CaregiverDashboardView from '../views/caregiver/CaregiverDashboardView.vue';
import AdminDashboardView from '../views/admin/AdminDashboardView.vue';

import ConsultationsView from '../views/shared/ConsultationsView.vue';
import ConsultationRoomView from '../views/shared/ConsultationRoomView.vue';
import NotificationsView from '../views/shared/NotificationsView.vue';
import SettingsView from '../views/shared/SettingsView.vue';

const routes = [
  { path: '/', name: 'landing', component: LandingView },
  { path: '/login', name: 'login', component: LoginView, meta: { guestOnly: true } },
  { path: '/register', name: 'register', component: RegisterView, meta: { guestOnly: true } },
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true },
    children: [
      // Patient
      { path: 'patient/dashboard', name: 'patient-dashboard', component: PatientDashboardView, meta: { roles: ['patient'] } },
      { path: 'patient/profile', name: 'patient-profile', component: PatientProfileView, meta: { roles: ['patient'] } },
      { path: 'patient/admission', name: 'patient-admission', component: VirtualAdmissionView, meta: { roles: ['patient'] } },
      { path: 'patient/symptoms', name: 'patient-symptoms', component: SymptomAssessmentView, meta: { roles: ['patient'] } },
      { path: 'patient/predictions', name: 'patient-predictions', component: PredictionResultsView, meta: { roles: ['patient'] } },
      { path: 'patient/monitoring', name: 'patient-monitoring', component: HealthMonitoringView, meta: { roles: ['patient'] } },
      { path: 'patient/reports', name: 'patient-reports', component: MedicalReportsView, meta: { roles: ['patient'] } },

      // Duty Doctor
      { path: 'doctor/dashboard', name: 'doctor-dashboard', component: DutyDoctorDashboardView, meta: { roles: ['duty_doctor', 'admin'] } },
      { path: 'doctor/patients/:id', name: 'doctor-patient-chart', component: DoctorPatientChartView, meta: { roles: ['duty_doctor', 'specialist_doctor', 'admin'] } },

      // Specialist Doctor
      { path: 'specialist/dashboard', name: 'specialist-dashboard', component: SpecialistDashboardView, meta: { roles: ['specialist_doctor', 'admin'] } },

      // Caregiver
      { path: 'caregiver/dashboard', name: 'caregiver-dashboard', component: CaregiverDashboardView, meta: { roles: ['caregiver'] } },

      // Admin
      { path: 'admin/dashboard', name: 'admin-dashboard', component: AdminDashboardView, meta: { roles: ['admin'] } },

      // Shared authenticated pages
      { path: 'consultations', name: 'consultations', component: ConsultationsView },
      { path: 'consultations/:id', name: 'consultation-room', component: ConsultationRoomView },
      { path: 'notifications', name: 'notifications', component: NotificationsView },
      { path: 'settings', name: 'settings', component: SettingsView },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

router.beforeEach((to) => {
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } };
  }
  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return authStore.homePathForRole();
  }
  if (to.meta.roles && authStore.user && !to.meta.roles.includes(authStore.user.role)) {
    return authStore.homePathForRole();
  }
  return true;
});

export default router;
