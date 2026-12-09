<template>
  <div class="space-y-6">
    <div v-if="msg" class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ msg }}</div>
    <div v-if="err" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">{{ err }}</div>

    <!-- Profile & Medical History -->
    <form @submit.prevent="saveProfile" class="grid lg:grid-cols-12 gap-6">
      <div class="lg:col-span-6 card p-6 space-y-4">
        <h2 class="text-lg font-bold text-navy-900">Personal & Emergency Information</h2>
        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="label-field">Full Name</label>
            <input v-model="form.name" required class="input-field" />
          </div>
          <div>
            <label class="label-field">Phone</label>
            <input v-model="form.phone" class="input-field" />
          </div>
          <div>
            <label class="label-field">Date of Birth</label>
            <input v-model="form.date_of_birth" type="date" class="input-field" />
          </div>
          <div>
            <label class="label-field">Age</label>
            <input v-model.number="form.age" type="number" min="0" max="125" class="input-field" />
          </div>
          <div>
            <label class="label-field">Gender</label>
            <select v-model="form.gender" class="input-field">
              <option value="">Select</option>
              <option value="Female">Female</option>
              <option value="Male">Male</option>
              <option value="Other">Other</option>
            </select>
          </div>
          <div>
            <label class="label-field">Blood Group</label>
            <input v-model="form.blood_group" class="input-field" placeholder="e.g. B+, O+" />
          </div>
        </div>
        <div>
          <label class="label-field">Home Address</label>
          <textarea v-model="form.address" rows="2" class="input-field"></textarea>
        </div>
        <div class="grid sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100">
          <div>
            <label class="label-field">Emergency Contact</label>
            <input v-model="form.emergency_contact_name" class="input-field" />
          </div>
          <div>
            <label class="label-field">Emergency Phone</label>
            <input v-model="form.emergency_contact_phone" class="input-field" />
          </div>
          <div>
            <label class="label-field">Relation</label>
            <input v-model="form.emergency_contact_relation" class="input-field" />
          </div>
        </div>
      </div>

      <div class="lg:col-span-6 card p-6 space-y-4">
        <h2 class="text-lg font-bold text-navy-900">Medical History & Medications</h2>
        <div>
          <label class="label-field">Existing Health Conditions</label>
          <textarea v-model="form.existing_conditions" rows="2" class="input-field" placeholder="e.g. Asthma, Diabetes, Hypertension"></textarea>
        </div>
        <div>
          <label class="label-field">Current Medication Information</label>
          <textarea v-model="form.current_medications" rows="2" class="input-field" placeholder="Current doctor-prescribed medications"></textarea>
        </div>
        <div>
          <label class="label-field">Past Surgeries / Hospitalizations</label>
          <textarea v-model="form.past_surgeries" rows="2" class="input-field"></textarea>
        </div>
        <div>
          <label class="label-field">Family Medical History</label>
          <textarea v-model="form.family_history" rows="2" class="input-field"></textarea>
        </div>
        <button type="submit" :disabled="saving" class="btn-primary w-full py-2.5">
          {{ saving ? 'Saving...' : 'Save Profile & Medical History' }}
        </button>
      </div>
    </form>

    <!-- Allergies + Caregiver Consent Management -->
    <div class="grid lg:grid-cols-12 gap-6">
      <!-- Allergies -->
      <div class="lg:col-span-6 card p-6 space-y-4">
        <h3 class="font-bold text-navy-900">Known Allergies</h3>
        <form @submit.prevent="addAllergy" class="grid sm:grid-cols-12 gap-2">
          <input v-model="allergyForm.allergen" required placeholder="Allergen (e.g. Penicillin)" class="input-field sm:col-span-4" />
          <select v-model="allergyForm.severity" class="input-field sm:col-span-3">
            <option value="mild">Mild</option>
            <option value="moderate">Moderate</option>
            <option value="severe">Severe</option>
          </select>
          <input v-model="allergyForm.reaction" placeholder="Reaction" class="input-field sm:col-span-3" />
          <button type="submit" class="btn-teal sm:col-span-2 text-xs">Add</button>
        </form>
        <div class="space-y-2">
          <div v-if="!allergies.length" class="text-xs text-slate-500">No known allergies recorded.</div>
          <div v-for="al in allergies" :key="al.id" class="flex items-center justify-between p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs">
            <div>
              <strong class="text-navy-900">{{ al.allergen }}</strong>
              <span class="ml-2 badge capitalize" :class="al.severity === 'severe' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'">{{ al.severity }}</span>
              <span v-if="al.reaction" class="ml-2 text-slate-600">— {{ al.reaction }}</span>
            </div>
            <button @click="removeAllergy(al.id)" class="text-rose-600 hover:underline font-semibold">Remove</button>
          </div>
        </div>
      </div>

      <!-- Explicit Caregiver Consent -->
      <div class="lg:col-span-6 card p-6 space-y-4">
        <div>
          <h3 class="font-bold text-navy-900">Authorized Caregivers (Consent Control)</h3>
          <p class="text-xs text-slate-500">Caregivers can only view your records if you explicitly authorize them here.</p>
        </div>
        <form @submit.prevent="authorizeCaregiver" class="grid sm:grid-cols-12 gap-2">
          <input v-model="cgForm.caregiver_email" type="email" required placeholder="Caregiver email" class="input-field sm:col-span-5" />
          <input v-model="cgForm.relationship" required placeholder="Relationship (e.g. Sister)" class="input-field sm:col-span-4" />
          <button type="submit" class="btn-primary sm:col-span-3 text-xs">Authorize</button>
        </form>
        <div class="space-y-2">
          <div v-if="!caregivers.length" class="text-xs text-slate-500">No caregivers authorized.</div>
          <div v-for="cg in caregivers" :key="cg.id" class="flex items-center justify-between p-3 rounded-lg border border-slate-200 text-xs">
            <div>
              <div class="font-semibold text-navy-900">{{ cg.caregiver?.name }} ({{ cg.relationship }})</div>
              <div class="text-slate-500">{{ cg.caregiver?.email }}</div>
            </div>
            <div class="flex items-center gap-2">
              <span class="badge capitalize" :class="cg.consent_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'">
                {{ cg.consent_status }}
              </span>
              <button v-if="cg.consent_status === 'approved'" @click="revokeCaregiver(cg.id)" class="text-rose-600 font-semibold hover:underline">
                Revoke
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../services/api';

const msg = ref('');
const err = ref('');
const saving = ref(false);
const allergies = ref([]);
const caregivers = ref([]);

const form = reactive({
  name: '',
  phone: '',
  date_of_birth: '',
  age: null,
  gender: '',
  blood_group: '',
  address: '',
  emergency_contact_name: '',
  emergency_contact_phone: '',
  emergency_contact_relation: '',
  existing_conditions: '',
  current_medications: '',
  past_surgeries: '',
  family_history: '',
});

const allergyForm = reactive({ allergen: '', severity: 'moderate', reaction: '' });
const cgForm = reactive({ caregiver_email: '', relationship: '' });

async function load() {
  const { data } = await api.get('/patient/profile');
  form.name = data.user?.name || '';
  form.phone = data.profile?.phone || data.user?.phone || '';
  form.date_of_birth = data.profile?.date_of_birth || '';
  form.age = data.profile?.age ?? null;
  form.gender = data.profile?.gender || '';
  form.blood_group = data.profile?.blood_group || '';
  form.address = data.profile?.address || '';
  form.emergency_contact_name = data.profile?.emergency_contact_name || '';
  form.emergency_contact_phone = data.profile?.emergency_contact_phone || '';
  form.emergency_contact_relation = data.profile?.emergency_contact_relation || '';
  form.existing_conditions = data.medical_history?.existing_conditions || '';
  form.current_medications = data.medical_history?.current_medications || '';
  form.past_surgeries = data.medical_history?.past_surgeries || '';
  form.family_history = data.medical_history?.family_history || '';
  allergies.value = data.allergies || [];
  caregivers.value = data.caregivers || [];
}

onMounted(load);

async function saveProfile() {
  saving.value = true;
  msg.value = '';
  err.value = '';
  try {
    await api.put('/patient/profile', form);
    msg.value = 'Profile and medical history saved successfully.';
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to save profile.';
  } finally {
    saving.value = false;
  }
}

async function addAllergy() {
  await api.post('/patient/allergies', allergyForm);
  allergyForm.allergen = '';
  allergyForm.reaction = '';
  await load();
}

async function removeAllergy(id) {
  await api.delete(`/patient/allergies/${id}`);
  await load();
}

async function authorizeCaregiver() {
  err.value = '';
  msg.value = '';
  try {
    await api.post('/patient/caregivers/authorize', cgForm);
    cgForm.caregiver_email = '';
    cgForm.relationship = '';
    msg.value = 'Caregiver authorized successfully.';
    await load();
  } catch (e) {
    err.value = e.response?.data?.message || 'Could not authorize caregiver.';
  }
}

async function revokeCaregiver(id) {
  await api.patch(`/patient/caregivers/${id}/revoke`);
  msg.value = 'Caregiver access revoked.';
  await load();
}
</script>
