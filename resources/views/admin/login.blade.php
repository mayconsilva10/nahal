{{-- Entrada da área administrativa. Sem link em lugar nenhum do app. --}}
<x-layouts::admin title="Entrar">
    <div class="mx-auto flex max-w-md flex-col">
        <div class="mb-6 flex justify-center">
            <x-logo />
        </div>

        <div class="mb-6">
            <h1 class="text-2xl font-bold text-ink">Área administrativa</h1>
            <p class="mt-1 text-muted">Entre com seu e-mail e senha de admin.</p>
        </div>

        <x-card class="lg:p-8">
            <form method="POST" action="{{ route('admin.entrar.enviar') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <x-input label="E-mail" name="email" type="email" :value="old('email')" icon="envelope" autocomplete="username" required autofocus />
                <x-input label="Senha" name="password" type="password" icon="lock" autocomplete="current-password" required />
                <x-button type="submit" size="lg" block>Entrar</x-button>
            </form>
        </x-card>
    </div>
</x-layouts::admin>
