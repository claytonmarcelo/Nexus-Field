@php($editando = $plano->exists)

<x-layouts.app
    :title="$editando ? 'Editar plano '.$plano->name : 'Novo plano'"
    subtitle="Defina preço, limites operacionais, aparência e módulos liberados no backend."
    :trilha="['Plataforma' => route('platform.plans.index'), 'Planos' => route('platform.plans.index'), $editando ? $plano->name : 'Novo' => null]"
>
    <x-ui.card>
        <form method="POST" action="{{ $editando ? route('platform.plans.update', $plano) : route('platform.plans.store') }}" data-nf-guard novalidate>
            @csrf
            @if ($editando)
                @method('PUT')
            @endif

            <div class="nf-form-secao">
                <h2>Identidade e preço</h2>
                <div class="nf-form-grade">
                    <x-ui.input label="Nome do plano" name="name" :value="old('name', $plano->name)" required placeholder="Ex.: Profissional" />
                    <x-ui.input label="Valor mensal (R$)" name="price_monthly" type="number" step="0.01" min="0" :value="old('price_monthly', $plano->price_monthly ?? 0)" required />
                    <x-ui.input label="Estrelas (1 a 5)" name="stars" type="number" min="1" max="5" :value="old('stars', $plano->stars ?? 3)" required />
                    <x-ui.input label="Ordem de exibição" name="sort_order" type="number" min="0" :value="old('sort_order', $plano->sort_order ?? 1)" required />
                    <x-ui.input label="Ícone do plano" name="icon" :value="old('icon', $plano->icon ?? 'fa-solid fa-layer-group')" required placeholder="fa-solid fa-compass" hint="Classe do ícone exibido no medalhão do plano." />

                    <div class="mb-3">
                        <label class="form-label" for="accent_tone">Tom da paleta NEXUS-FIELD</label>
                        <select class="form-select" id="accent_tone" name="accent_tone" required>
                            @foreach ($tons as $chave => $rotulo)
                                <option value="{{ $chave }}" @selected(old('accent_tone', $plano->accent_tone ?? 'core') === $chave)>
                                    {{ $rotulo }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <x-ui.input label="Descrição curta" name="description" :value="old('description', $plano->description)" placeholder="Resumo objetivo do público-alvo deste plano" />
            </div>

            <div class="nf-form-secao">
                <h2>Limites operacionais</h2>
                <div class="nf-form-grade">
                    <x-ui.input label="Máximo de usuários" name="max_users" type="number" min="1" :value="old('max_users', $plano->max_users ?? 5)" required />
                    <x-ui.input label="Máximo de técnicos" name="max_technicians" type="number" min="1" :value="old('max_technicians', $plano->max_technicians ?? 5)" required />
                    <x-ui.input label="Máximo de clientes" name="max_clients" type="number" min="1" :value="old('max_clients', $plano->max_clients ?? 250)" required />
                    <x-ui.input label="Ordens de serviço / mês" name="max_service_orders_per_month" type="number" min="1" :value="old('max_service_orders_per_month', $plano->max_service_orders_per_month ?? 500)" required />
                </div>
            </div>

            <div class="nf-form-secao">
                <h2>Módulos liberados neste plano</h2>
                <p class="nf-text-muted-2">Apenas os módulos marcados abaixo ficam acessíveis para empresas assinantes deste plano.</p>

                @php($selecionados = old('features', $plano->features ?? []))
                <div class="nf-check-grade">
                    @foreach ($catalogoFeatures as $chave => $rotulo)
                        <div class="nf-check-celula">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="features[]" id="feat-{{ $chave }}" value="{{ $chave }}"
                                    @checked(in_array($chave, is_array($selecionados) ? $selecionados : [], true))>
                                <label class="form-check-label" for="feat-{{ $chave }}">{{ $rotulo }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $plano->is_active ?? true))>
                <label class="form-check-label" for="is_active">Plano ativo e visível para contratação</label>
            </div>

            <div class="nf-form-acoes">
                <x-ui.button type="submit" variant="primary" icon="fa-solid fa-floppy-disk">
                    {{ $editando ? 'Salvar alterações' : 'Criar plano' }}
                </x-ui.button>
                <x-ui.button :href="route('platform.plans.index')" variant="ghost">
                    Cancelar
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.app>
