<template>
  <div v-if="consultation" class="space-y-5">
    <!-- Room Header -->
    <div class="card p-4 bg-navy-900 text-white flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="text-xs text-tealcare-100 font-semibold uppercase">WebRTC Virtual Consultation Room</div>
        <h2 class="text-lg font-bold">
          {{ consultation.patient?.name }} ↔ Dr. {{ consultation.doctor?.name }}
        </h2>
        <div class="text-xs text-slate-300">
          Room Code: <span class="font-mono text-tealcare-100">{{ consultation.room_code }}</span> ·
          Signaling: <span :class="wsConnected ? 'text-emerald-300' : 'text-amber-300'">{{ wsConnected ? 'Connected' : 'Disconnected' }}</span> ·
          Status: <strong class="uppercase">{{ consultation.status }}</strong>
        </div>
      </div>
      <div class="flex flex-wrap gap-2">
        <button v-if="!joined" @click="joinCall" class="btn-teal text-xs">Join Meeting Room</button>
        <button v-if="joined" @click="toggleMic" class="btn-secondary text-xs">{{ micEnabled ? 'Mute Mic' : 'Unmute Mic' }}</button>
        <button v-if="joined" @click="toggleCam" class="btn-secondary text-xs">{{ camEnabled ? 'Camera Off' : 'Camera On' }}</button>
        <button v-if="joined" @click="leaveCall" class="btn-danger text-xs">Leave Room</button>
      </div>
    </div>

    <div v-if="mediaNotice" class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs">
      {{ mediaNotice }}
    </div>

    <!-- Video + Live Chat -->
    <div class="grid lg:grid-cols-12 gap-5">
      <div class="lg:col-span-8 space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <div class="card overflow-hidden bg-slate-900 relative aspect-video flex items-center justify-center">
            <video ref="localVideo" autoplay muted playsinline class="w-full h-full object-cover"></video>
            <div v-if="!localStreamActive" class="absolute inset-0 flex flex-col items-center justify-center text-slate-400 text-xs">
              <span>Local Camera Preview</span>
              <span class="text-[11px] mt-1">Click "Join Meeting Room" to start</span>
            </div>
            <span class="absolute bottom-2 left-2 px-2 py-0.5 rounded bg-black/60 text-white text-[11px]">
              You ({{ authStore.user?.name }})
            </span>
          </div>

          <div class="card overflow-hidden bg-slate-900 relative aspect-video flex items-center justify-center">
            <video ref="remoteVideo" autoplay playsinline class="w-full h-full object-cover"></video>
            <div v-if="!remoteStreamActive" class="absolute inset-0 flex flex-col items-center justify-center text-slate-400 text-xs text-center px-4">
              <span>Waiting for remote participant...</span>
              <span class="text-[11px] mt-1">Open this same consultation room in another browser/user session to connect peer-to-peer.</span>
            </div>
            <span class="absolute bottom-2 left-2 px-2 py-0.5 rounded bg-black/60 text-white text-[11px]">
              Remote Participant ({{ remotePeerName || 'Waiting' }})
            </span>
          </div>
        </div>

        <!-- Network / STUN-TURN Documentation Notice (Required by Section 15) -->
        <div class="p-3.5 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-600">
          <strong>Local WebRTC Architecture Note:</strong> This room uses local WebSocket signaling (<code>{{ signalingUrl }}</code>) and browser WebRTC PeerConnection without paid video APIs. On the same LAN or localhost, host ICE candidates connect directly. For cross-NAT / cross-network production deployments, self-hosted STUN/TURN infrastructure (e.g., coturn) is required.
        </div>

        <!-- Doctor Notes & Follow-Up (Doctor Editable, Patient Readable) -->
        <div class="card p-5 space-y-3">
          <h3 class="font-bold text-navy-900 text-sm">Consultation Notes & Follow-Up Recommendations</h3>
          <div v-if="isDoctor" class="space-y-3">
            <div>
              <label class="label-field">Clinical / Specialist Notes</label>
              <textarea v-model="notesForm.specialist_notes" rows="3" class="input-field text-sm" placeholder="Document consultation findings..."></textarea>
            </div>
            <div>
              <label class="label-field">Follow-Up Recommendations</label>
              <textarea v-model="notesForm.follow_up_recommendations" rows="2" class="input-field text-sm" placeholder="Next steps, monitoring schedule, follow-up timeframe..."></textarea>
            </div>
            <div class="flex flex-wrap gap-2">
              <button @click="saveNotes('in_progress')" class="btn-secondary text-xs">Save Notes</button>
              <button @click="saveNotes('completed')" class="btn-teal text-xs">Save & Complete Consultation</button>
            </div>
            <div v-if="savedMsg" class="text-xs text-emerald-700 font-medium">{{ savedMsg }}</div>
          </div>
          <div v-else class="space-y-2 text-sm">
            <div><strong class="text-navy-900">Doctor Notes:</strong> {{ consultation.specialist_notes || 'Pending doctor documentation.' }}</div>
            <div><strong class="text-navy-900">Follow-up:</strong> {{ consultation.follow_up_recommendations || 'No follow-up notes yet.' }}</div>
          </div>
        </div>
      </div>

      <!-- In-call Chat -->
      <div class="lg:col-span-4 card p-4 flex flex-col h-[520px]">
        <h3 class="font-bold text-navy-900 text-sm pb-3 border-b border-slate-200">In-Room Secure Chat</h3>
        <div class="flex-1 overflow-y-auto py-3 space-y-2 text-xs">
          <div v-if="!chatMessages.length" class="text-slate-400 text-center py-6">No messages yet.</div>
          <div v-for="(m, idx) in chatMessages" :key="idx" class="p-2.5 rounded-lg" :class="m.self ? 'bg-medical-50 ml-4' : 'bg-slate-100 mr-4'">
            <div class="font-bold text-navy-900 text-[11px]">{{ m.sender }}</div>
            <div class="text-slate-700 mt-0.5">{{ m.text }}</div>
          </div>
        </div>
        <form @submit.prevent="sendChat" class="pt-3 border-t border-slate-200 flex gap-2">
          <input v-model="chatInput" placeholder="Type a message..." class="input-field text-xs py-2" :disabled="!wsConnected" />
          <button type="submit" class="btn-primary text-xs px-3" :disabled="!wsConnected || !chatInput.trim()">Send</button>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../services/api';
import { authStore } from '../../stores/auth';

const route = useRoute();
const consultId = Number(route.params.id);

const consultation = ref(null);
const signalingUrl = ref('ws://127.0.0.1:8081');
const localVideo = ref(null);
const remoteVideo = ref(null);

const joined = ref(false);
const wsConnected = ref(false);
const localStreamActive = ref(false);
const remoteStreamActive = ref(false);
const remotePeerName = ref('');
const micEnabled = ref(true);
const camEnabled = ref(true);
const mediaNotice = ref('');
const chatMessages = ref([]);
const chatInput = ref('');
const savedMsg = ref('');

const notesForm = reactive({ specialist_notes: '', follow_up_recommendations: '' });

const isDoctor = computed(() => ['duty_doctor', 'specialist_doctor', 'admin'].includes(authStore.user?.role));

let ws = null;
let pc = null;
let localStream = null;

onMounted(async () => {
  const { data } = await api.get(`/consultations/${consultId}`);
  consultation.value = data.consultation;
  if (data.signaling_ws_url) signalingUrl.value = data.signaling_ws_url;
  notesForm.specialist_notes = data.consultation.specialist_notes || '';
  notesForm.follow_up_recommendations = data.consultation.follow_up_recommendations || '';
});

function createPeerConnection(targetId = null) {
  pc = new RTCPeerConnection({ iceServers: [] }); // Local host-candidate ICE (no external servers required)

  if (localStream) {
    localStream.getTracks().forEach((track) => pc.addTrack(track, localStream));
  }

  pc.ontrack = (event) => {
    if (remoteVideo.value && event.streams[0]) {
      remoteVideo.value.srcObject = event.streams[0];
      remoteStreamActive.value = true;
    }
  };

  pc.onicecandidate = (event) => {
    if (event.candidate && ws && ws.readyState === WebSocket.OPEN) {
      ws.send(JSON.stringify({ type: 'ice-candidate', targetId, payload: event.candidate }));
    }
  };
}

async function joinCall() {
  mediaNotice.value = '';
  try {
    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
      localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
      if (localVideo.value) localVideo.value.srcObject = localStream;
      localStreamActive.value = true;
    }
  } catch {
    mediaNotice.value = 'Camera/microphone unavailable or permission denied. Connected in signaling & live chat mode.';
  }

  joined.value = true;

  if (consultation.value?.status === 'scheduled') {
    await api.patch(`/consultations/${consultId}`, { status: 'in_progress' });
    consultation.value.status = 'in_progress';
  }

  ws = new WebSocket(signalingUrl.value);
  ws.onopen = () => {
    wsConnected.value = true;
    ws.send(JSON.stringify({
      type: 'join',
      roomId: consultation.value.room_code,
      userId: authStore.user?.id,
      userName: authStore.user?.name,
      userRole: authStore.user?.role,
    }));
  };

  ws.onerror = () => {
    mediaNotice.value = `Could not reach local signaling server at ${signalingUrl.value}. Start signaling-server/server.js to enable live WebRTC & chat.`;
  };

  ws.onclose = () => {
    wsConnected.value = false;
  };

  ws.onmessage = async (event) => {
    const msg = JSON.parse(event.data);
    if (msg.type === 'peer-joined') {
      remotePeerName.value = msg.user?.name || 'Participant';
      createPeerConnection(msg.clientId);
      const offer = await pc.createOffer();
      await pc.setLocalDescription(offer);
      ws.send(JSON.stringify({ type: 'offer', targetId: msg.clientId, payload: offer }));
    } else if (msg.type === 'offer') {
      remotePeerName.value = msg.user?.name || 'Participant';
      createPeerConnection(msg.fromId);
      await pc.setRemoteDescription(new RTCSessionDescription(msg.payload));
      const answer = await pc.createAnswer();
      await pc.setLocalDescription(answer);
      ws.send(JSON.stringify({ type: 'answer', targetId: msg.fromId, payload: answer }));
    } else if (msg.type === 'answer' && pc) {
      await pc.setRemoteDescription(new RTCSessionDescription(msg.payload));
    } else if (msg.type === 'ice-candidate' && pc && msg.payload) {
      try {
        await pc.addIceCandidate(new RTCIceCandidate(msg.payload));
      } catch {
        // ignore stale ICE
      }
    } else if (msg.type === 'chat') {
      chatMessages.value.push({ sender: msg.user?.name || 'Participant', text: msg.text, self: false });
    } else if (msg.type === 'peer-left') {
      remotePeerName.value = '';
      remoteStreamActive.value = false;
    }
  };
}

function toggleMic() {
  if (!localStream) return;
  micEnabled.value = !micEnabled.value;
  localStream.getAudioTracks().forEach((t) => (t.enabled = micEnabled.value));
}

function toggleCam() {
  if (!localStream) return;
  camEnabled.value = !camEnabled.value;
  localStream.getVideoTracks().forEach((t) => (t.enabled = camEnabled.value));
}

function sendChat() {
  const txt = chatInput.value.trim();
  if (!txt || !ws || ws.readyState !== WebSocket.OPEN) return;
  ws.send(JSON.stringify({ type: 'chat', text: txt }));
  chatMessages.value.push({ sender: authStore.user?.name || 'You', text: txt, self: true });
  chatInput.value = '';
}

function leaveCall() {
  if (ws && ws.readyState === WebSocket.OPEN) {
    ws.send(JSON.stringify({ type: 'leave' }));
    ws.close();
  }
  if (pc) {
    pc.close();
    pc = null;
  }
  if (localStream) {
    localStream.getTracks().forEach((t) => t.stop());
    localStream = null;
  }
  joined.value = false;
  wsConnected.value = false;
  localStreamActive.value = false;
  remoteStreamActive.value = false;
}

async function saveNotes(status) {
  const { data } = await api.patch(`/consultations/${consultId}`, {
    status,
    specialist_notes: notesForm.specialist_notes,
    follow_up_recommendations: notesForm.follow_up_recommendations,
  });
  consultation.value = data.consultation;
  savedMsg.value = status === 'completed' ? 'Consultation completed and notes saved.' : 'Consultation notes saved.';
}

onBeforeUnmount(leaveCall);
</script>
