import { reactive } from 'vue';
import api from '../services/api';

const savedUser = (() => {
  try {
    return JSON.parse(localStorage.getItem('jotno_user') || 'null');
  } catch {
    return null;
  }
})();

export const authStore = reactive({
  token: localStorage.getItem('jotno_token') || null,
  user: savedUser,
  unreadNotifications: 0,

  get isAuthenticated() {
    return Boolean(this.token && this.user);
  },

  setSession(token, user) {
    this.token = token;
    this.user = user;
    localStorage.setItem('jotno_token', token);
    localStorage.setItem('jotno_user', JSON.stringify(user));
  },

  clearSession() {
    this.token = null;
    this.user = null;
    this.unreadNotifications = 0;
    localStorage.removeItem('jotno_token');
    localStorage.removeItem('jotno_user');
  },

  async refreshMe() {
    if (!this.token) return null;
    try {
      const { data } = await api.get('/auth/me');
      this.user = data.user;
      this.unreadNotifications = data.unread_notifications || 0;
      localStorage.setItem('jotno_user', JSON.stringify(data.user));
      return data.user;
    } catch {
      this.clearSession();
      return null;
    }
  },

  async logout() {
    try {
      await api.post('/auth/logout');
    } catch {
      // ignore network error on logout
    }
    this.clearSession();
  },

  homePathForRole(role = this.user?.role) {
    const map = {
      patient: '/patient/dashboard',
      caregiver: '/caregiver/dashboard',
      duty_doctor: '/doctor/dashboard',
      specialist_doctor: '/specialist/dashboard',
      admin: '/admin/dashboard',
    };
    return map[role] || '/';
  },
});
