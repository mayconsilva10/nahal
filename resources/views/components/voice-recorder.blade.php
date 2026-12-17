{{--
    Gravador de voz com o botão de microfone.
    O componente Livewire da página precisa ter: a propriedade $micState (idle, recording, processing) e os métodos
    startRecording(), stopRecording(), microphoneDenied(), recordingFailed() e receiveAudio(string $audio, string $mimeType).
    Com "real-voice" falso (sem IA), nada é gravado: a página simula a transcrição enquanto micState é "processing".
    "simulate": "voz" pula o pedido do microfone; "microfone-negado" simula a permissão negada.
--}}
@props(['state' => 'idle', 'realVoice' => false, 'simulate' => null, 'label' => null])

<div
    {{ $attributes->class('flex flex-col items-center gap-2') }}
    x-data="{
        simulate: @js($simulate),
        realVoice: @js($realVoice),
        maxSeconds: 120,
        stream: null,
        recorder: null,
        chunks: [],
        seconds: 0,
        timer: null,
        async start() {
            if (this.simulate === 'microfone-negado') {
                $wire.microphoneDenied();
                return;
            }
            if (this.simulate !== 'voz') {
                if (! navigator.mediaDevices?.getUserMedia) {
                    $wire.recordingFailed();
                    return;
                }
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                } catch (error) {
                    ['NotAllowedError', 'SecurityError'].includes(error.name) ? $wire.microphoneDenied() : $wire.recordingFailed();
                    return;
                }
            }
            if (this.realVoice) {
                try {
                    this.record();
                } catch (error) {
                    this.release();
                    $wire.recordingFailed();
                    return;
                }
            }
            this.seconds = 0;
            clearInterval(this.timer);
            this.timer = setInterval(() => {
                this.seconds++;
                if (this.seconds >= this.maxSeconds) this.stop();
            }, 1000);
            $wire.startRecording();
        },
        record() {
            const type = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm', 'audio/mp4']
                .find((candidate) => window.MediaRecorder?.isTypeSupported(candidate));
            this.chunks = [];
            this.recorder = new MediaRecorder(this.stream, type ? { mimeType: type } : {});
            this.recorder.ondataavailable = (event) => { if (event.data.size) this.chunks.push(event.data) };
            this.recorder.onstop = () => this.send();
            this.recorder.start();
        },
        send() {
            const type = (this.recorder?.mimeType || this.chunks[0]?.type || 'audio/webm').split(';')[0];
            const blob = new Blob(this.chunks, { type });
            this.chunks = [];
            if (! blob.size) {
                $wire.recordingFailed();
                return;
            }
            const reader = new FileReader();
            reader.onloadend = () => $wire.receiveAudio(String(reader.result).split(',')[1] ?? '', type);
            reader.onerror = () => $wire.recordingFailed();
            reader.readAsDataURL(blob);
        },
        stop() {
            if (this.recorder?.state === 'recording') this.recorder.stop();
            this.release();
            $wire.stopRecording();
        },
        release() {
            clearInterval(this.timer);
            if (this.recorder?.state === 'recording') {
                this.recorder.onstop = null;
                this.recorder.stop();
            }
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
        },
        destroy() {
            this.release();
        },
        toggle() {
            $wire.micState === 'recording' ? this.stop() : this.start();
        },
        get elapsed() {
            return String(Math.floor(this.seconds / 60)).padStart(2, '0') + ':' + String(this.seconds % 60).padStart(2, '0');
        },
    }"
    x-init="$wire.$watch('micState', (state) => { if (state !== 'recording') release() })"
>
    <x-mic-button :state="$state" :label="$state === 'idle' ? $label : null" x-on:click="toggle()" />

    @if ($state === 'recording')
        <p class="text-sm tabular-nums text-muted" x-text="elapsed" aria-label="{{ __('Tempo de gravação') }}">00:00</p>
    @endif
</div>
