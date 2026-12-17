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
     * Conversa de WhatsApp que alterna entre tipos de negócio: as mensagens de um segmento chegam uma a uma (o
     * assistente "digita" antes de responder), a conversa fica completa alguns segundos e passa para o próximo.
     * `segments` traz, para cada segmento, quem manda cada mensagem ('client' ou 'assistant'); depois das mensagens
     * aparece o aviso final (ex.: "Serviço marcado na agenda").
     * Para fora da tela, com a aba escondida e pelo botão "Pausar"; com o mouse ou o foco em cima, termina a conversa
     * mas não troca de segmento. Escolher um segmento mostra a conversa dele e espera mais antes de seguir.
     * Com movimento reduzido, tudo fica completo e parado (os botões de segmento continuam funcionando).
     */
    Alpine.data('landingSegments', (segments) => ({
        segments,
        current: 0,
        shown: 0,
        typing: false,
        reduced: false,
        visible: false,
        hovering: false,
        stopped: false,
        chosen: false,
        timer: null,

        init() {
            this.reduced = prefersReducedMotion();

            if (this.reduced) {
                this.shown = this.total();

                return;
            }

            this.stopObserving = whenVisible(
                this.$el,
                () => {
                    this.visible = true;
                    this.resume();
                },
                () => {
                    this.visible = false;
                    this.halt();
                },
                0.3,
            );

            this.onVisibilityChange = () => (document.hidden ? this.halt() : this.resume());
            document.addEventListener('visibilitychange', this.onVisibilityChange);
        },

        total() {
            return this.segments[this.current].length + 1;
        },

        running() {
            return this.visible && !this.stopped && !document.hidden;
        },

        halt() {
            clearTimeout(this.timer);
            this.timer = null;
            this.typing = false;
        },

        resume() {
            if (this.reduced || !this.running() || this.timer !== null) {
                return;
            }

            this.timer = setTimeout(() => this.next(), 600);
        },

        next() {
            this.timer = null;

            if (!this.running()) {
                return;
            }

            if (this.shown >= this.total()) {
                if (this.hovering) {
                    this.timer = setTimeout(() => this.next(), 1000);

                    return;
                }

                const hold = this.chosen ? 9000 : 4000;

                this.timer = setTimeout(() => (this.hovering ? this.next() : this.show((this.current + 1) % this.segments.length)), hold);

                return;
            }

            const role = this.segments[this.current][this.shown];

            if (role === 'assistant' && !this.typing) {
                this.typing = true;
                this.timer = setTimeout(() => this.next(), 1300);

                return;
            }

            this.typing = false;
            this.shown++;
            this.timer = setTimeout(() => this.next(), this.shown === 1 ? 800 : 1100);
        },

        show(index, chosen = false) {
            this.halt();
            this.chosen = chosen;
            this.current = index;
            this.shown = this.reduced || !this.running() ? this.total() : 0;
            this.revealChip(index);

            if (!this.reduced && this.running()) {
                this.timer = setTimeout(() => this.next(), 500);
            }
        },

        /**
         * No celular os botões de segmento rolam de lado: mantém o botão do segmento atual à vista (sem rolar a página).
         */
        revealChip(index) {
            const chip = this.$el.querySelectorAll('.segment-chip')[index];
            const row = chip?.parentElement;

            if (!row || row.scrollWidth <= row.clientWidth) {
                return;
            }

            row.scrollTo({ left: chip.offsetLeft - row.offsetLeft - 16, behavior: this.reduced ? 'auto' : 'smooth' });
        },

        select(index) {
            if (index === this.current && this.shown >= this.total()) {
                return;
            }

            this.show(index, true);
        },

        hover(isHovering) {
            this.hovering = isHovering;
        },

        toggle() {
            this.stopped = !this.stopped;

            if (this.stopped) {
                this.halt();
                this.shown = this.total();
            } else {
                this.resume();
            }
        },

        destroy() {
            this.halt();
            this.stopObserving?.();
            document.removeEventListener('visibilitychange', this.onVisibilityChange);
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
