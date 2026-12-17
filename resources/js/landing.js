/**
 * Animações da landing page (só Alpine.js, que já vem com o Livewire).
 * Quem pede menos movimento no aparelho (prefers-reduced-motion) vê tudo parado e completo.
 */
const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Observa quando o elemento entra na tela e chama o callback; devolve a função que para de observar.
 */
const whenVisible = (element, onEnter, onLeave = null, threshold = 0.25) => {
    if (!('IntersectionObserver' in window)) {
        onEnter();

        return () => {};
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    onEnter();
                } else if (onLeave) {
                    onLeave();
                }
            });
        },
        { threshold },
    );

    observer.observe(element);

    return () => observer.disconnect();
};

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    /**
     * Mostra o bloco suavemente quando ele aparece na tela. Sem JavaScript o bloco fica sempre visível.
     */
    Alpine.data('landingReveal', () => ({
        init() {
            if (prefersReducedMotion()) {
                return;
            }

            this.$el.classList.add('reveal-pending');

            const stop = whenVisible(this.$el, () => {
                this.$el.classList.remove('reveal-pending');
                stop();
            }, null, 0.15);
        },
    }));

    /**
     * Conversa de WhatsApp: as mensagens chegam uma a uma e o assistente "digita" antes de responder.
     * Repete enquanto a conversa estiver na tela.
     */
    Alpine.data('landingChat', (total) => ({
        total,
        shown: total,
        typing: false,
        timer: null,
        running: false,

        init() {
            if (prefersReducedMotion()) {
                return;
            }

            this.shown = 0;

            whenVisible(this.$el, () => this.start(), () => this.stop());
        },

        isAssistant(index) {
            return index % 2 === 1;
        },

        start() {
            if (this.running) {
                return;
            }

            this.running = true;
            this.next();
        },

        stop() {
            this.running = false;
            this.typing = false;
            clearTimeout(this.timer);
        },

        next() {
            if (!this.running) {
                return;
            }

            if (this.shown >= this.total) {
                this.timer = setTimeout(() => {
                    this.shown = 0;
                    this.next();
                }, 5000);

                return;
            }

            if (this.isAssistant(this.shown) && !this.typing) {
                this.typing = true;
                this.timer = setTimeout(() => this.next(), 1400);

                return;
            }

            this.typing = false;
            this.shown++;
            this.timer = setTimeout(() => this.next(), this.shown === 1 ? 900 : 1200);
        },

        destroy() {
            this.stop();
        },
    }));

    /**
     * Como funciona: os passos acendem um depois do outro quando a seção aparece.
     */
    Alpine.data('landingSteps', (total) => ({
        total,
        lit: total,

        init() {
            if (prefersReducedMotion()) {
                return;
            }

            this.lit = 0;

            const stop = whenVisible(this.$el, () => {
                stop();

                for (let step = 1; step <= this.total; step++) {
                    setTimeout(() => {
                        this.lit = step;
                    }, step * 450);
                }
            });
        },
    }));
});
