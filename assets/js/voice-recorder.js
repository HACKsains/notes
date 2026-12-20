/**
 * ==============================================================================
 * ILMUNA NOTES — VOICE RECORDER ENGINE (MediaRecorder + Web Audio Waveform + Live Speech)
 * Standar: Vanilla ES6+, Zero External Framework, Wajib window.Ilmuna untuk notifikasi
 * ==============================================================================
 */
(function (global) {
    'use strict';

    class IlmunaVoiceRecorder {
        constructor(opts) {
            this.canvas = opts.canvas || null;
            this.timerEl = opts.timerEl || null;
            this.statusEl = opts.statusEl || null;
            this.transcriptEl = opts.transcriptEl || null;
            this.previewAudioEl = opts.previewAudioEl || null;
            this.onStateChange = typeof opts.onStateChange === 'function' ? opts.onStateChange : function () {};

            this.mediaStream = null;
            this.mediaRecorder = null;
            this.audioCtx = null;
            this.analyser = null;
            this.rafId = null;
            this.chunks = [];
            this.audioBlob = null;
            this.audioMime = 'audio/webm';
            this.seconds = 0;
            this.timerInterval = null;
            this.state = 'idle'; // idle | recording | paused | stopped
            this.recognition = null;
            this.finalTranscript = '';
        }

        pickSupportedMime() {
            const candidates = [
                'audio/webm;codecs=opus',
                'audio/webm',
                'audio/mp4',
                'audio/ogg;codecs=opus'
            ];
            if (!global.MediaRecorder || typeof MediaRecorder.isTypeSupported !== 'function') {
                return '';
            }
            for (const m of candidates) {
                if (MediaRecorder.isTypeSupported(m)) return m;
            }
            return '';
        }

        formatTime(totalSec) {
            const h = String(Math.floor(totalSec / 3600)).padStart(2, '0');
            const m = String(Math.floor((totalSec % 3600) / 60)).padStart(2, '0');
            const s = String(totalSec % 60).padStart(2, '0');
            return `${h}:${m}:${s}`;
        }

        updateUI(state, label) {
            this.state = state;
            if (this.statusEl) {
                this.statusEl.classList.toggle('is-recording', state === 'recording');
                const txt = this.statusEl.querySelector('.voice-status-text');
                if (txt) txt.textContent = label;
            }
            this.onStateChange(state, this.audioBlob, this.seconds);
        }

        startWaveform() {
            if (!this.canvas || !this.analyser) return;
            const ctx = this.canvas.getContext('2d');
            const bufferLen = this.analyser.frequencyBinCount;
            const dataArray = new Uint8Array(bufferLen);

            const draw = () => {
                if (this.state !== 'recording') return;
                this.rafId = requestAnimationFrame(draw);
                this.analyser.getByteTimeDomainData(dataArray);

                const w = this.canvas.width;
                const h = this.canvas.height;
                ctx.fillStyle = 'rgba(6, 17, 34, 0.92)';
                ctx.fillRect(0, 0, w, h);

                ctx.lineWidth = 2.4;
                ctx.strokeStyle = '#52B2DC';
                ctx.beginPath();

                const sliceW = w / bufferLen;
                let x = 0;
                for (let i = 0; i < bufferLen; i++) {
                    const v = dataArray[i] / 128.0;
                    const y = (v * h) / 2;
                    if (i === 0) ctx.moveTo(x, y);
                    else ctx.lineTo(x, y);
                    x += sliceW;
                }
                ctx.lineTo(w, h / 2);
                ctx.stroke();
            };
            draw();
        }

        startLiveSpeechPreview() {
            const SpeechRec = global.SpeechRecognition || global.webkitSpeechRecognition;
            if (!SpeechRec || !this.transcriptEl) return;

            try {
                this.recognition = new SpeechRec();
                this.recognition.lang = 'id-ID';
                this.recognition.continuous = true;
                this.recognition.interimResults = true;

                this.finalTranscript = (this.transcriptEl.value || '').trim();
                this.recognition.onresult = (event) => {
                    let interim = '';
                    for (let i = event.resultIndex; i < event.results.length; i++) {
                        const part = event.results[i][0].transcript;
                        if (event.results[i].isFinal) {
                            this.finalTranscript = (this.finalTranscript + ' ' + part).trim();
                        } else {
                            interim += part;
                        }
                    }
                    this.transcriptEl.value = (this.finalTranscript + (interim ? ' ' + interim : '')).trim();
                };
                this.recognition.onerror = () => {};
                this.recognition.onend = () => {
                    if (this.state === 'recording' && this.recognition) {
                        try { this.recognition.start(); } catch (_) {}
                    }
                };
                this.recognition.start();
            } catch (_) {}
        }

        stopLiveSpeechPreview() {
            if (this.recognition) {
                const rec = this.recognition;
                this.recognition = null;
                try { rec.stop(); } catch (_) {}
            }
        }

        async start() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                if (global.Ilmuna) {
                    global.Ilmuna.error('Mikrofon Tidak Didukung', 'Gunakan Chrome/Edge/Safari modern melalui HTTPS atau localhost.');
                }
                return;
            }
            try {
                this.chunks = [];
                this.audioBlob = null;
                this.seconds = 0;
                if (this.timerEl) this.timerEl.textContent = '00:00:00';
                if (this.previewAudioEl) {
                    this.previewAudioEl.style.display = 'none';
                    this.previewAudioEl.removeAttribute('src');
                }

                this.mediaStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                const mime = this.pickSupportedMime();
                this.audioMime = mime || 'audio/webm';
                this.mediaRecorder = mime
                    ? new MediaRecorder(this.mediaStream, { mimeType: mime })
                    : new MediaRecorder(this.mediaStream);

                this.mediaRecorder.ondataavailable = (ev) => {
                    if (ev.data && ev.data.size > 0) this.chunks.push(ev.data);
                };
                this.mediaRecorder.onstop = () => {
                    this.audioBlob = new Blob(this.chunks, { type: this.audioMime });
                    if (this.previewAudioEl) {
                        this.previewAudioEl.src = URL.createObjectURL(this.audioBlob);
                        this.previewAudioEl.style.display = 'block';
                    }
                    this.updateUI('stopped', 'Rekaman Siap Diproses');
                };

                // AudioContext Waveform
                const AudioCtx = global.AudioContext || global.webkitAudioContext;
                if (AudioCtx) {
                    this.audioCtx = new AudioCtx();
                    const src = this.audioCtx.createMediaStreamSource(this.mediaStream);
                    this.analyser = this.audioCtx.createAnalyser();
                    this.analyser.fftSize = 1024;
                    src.connect(this.analyser);
                }

                this.mediaRecorder.start(1000);
                this.updateUI('recording', 'LIVE · Sedang Merekam');
                this.startWaveform();
                this.startLiveSpeechPreview();

                clearInterval(this.timerInterval);
                this.timerInterval = setInterval(() => {
                    if (this.state === 'recording') {
                        this.seconds++;
                        if (this.timerEl) this.timerEl.textContent = this.formatTime(this.seconds);
                    }
                }, 1000);
            } catch (err) {
                if (global.Ilmuna) {
                    global.Ilmuna.warning('Izin Mikrofon Ditolak', 'Aktifkan akses mikrofon pada browser Anda lalu coba kembali.');
                }
            }
        }

        togglePause() {
            if (!this.mediaRecorder) return;
            if (this.state === 'recording' && typeof this.mediaRecorder.pause === 'function') {
                this.mediaRecorder.pause();
                this.stopLiveSpeechPreview();
                this.updateUI('paused', 'Dijeda');
            } else if (this.state === 'paused' && typeof this.mediaRecorder.resume === 'function') {
                this.mediaRecorder.resume();
                this.updateUI('recording', 'LIVE · Sedang Merekam');
                this.startWaveform();
                this.startLiveSpeechPreview();
            }
        }

        stop() {
            clearInterval(this.timerInterval);
            if (this.rafId) cancelAnimationFrame(this.rafId);
            this.stopLiveSpeechPreview();
            if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
                this.mediaRecorder.stop();
            }
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach((t) => t.stop());
                this.mediaStream = null;
            }
            if (this.audioCtx) {
                try { this.audioCtx.close(); } catch (_) {}
                this.audioCtx = null;
            }
        }

        reset() {
            this.stop();
            this.chunks = [];
            this.audioBlob = null;
            this.seconds = 0;
            this.finalTranscript = '';
            if (this.timerEl) this.timerEl.textContent = '00:00:00';
            if (this.transcriptEl) this.transcriptEl.value = '';
            if (this.previewAudioEl) {
                this.previewAudioEl.style.display = 'none';
                this.previewAudioEl.removeAttribute('src');
            }
            if (this.canvas) {
                const ctx = this.canvas.getContext('2d');
                ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
            }
            this.updateUI('idle', 'Siap Merekam Suara');
        }
    }

    global.IlmunaVoiceRecorder = IlmunaVoiceRecorder;
})(window);
