@php
    $filieres = collect($filieres ?? []);
    $annees = collect($annees ?? []);
    $niveaux = collect($niveaux ?? []);
    $scopeFilieres = $scopeFilieres ?? null;

    if (is_array($scopeFilieres) && $scopeFilieres !== []) {
        $allowedIds = $filieres->whereIn('code', $scopeFilieres)->pluck('id');
    } else {
        $allowedIds = null;
    }

    $role = $roleKey ?? 'admin';
    $prepareRoute = \Illuminate\Support\Facades\Route::has($role.'.pv.prepare')
        ? route($role.'.pv.prepare')
        : route('admin.pv.prepare');
@endphp

<div class="admin-modal" id="pv-choice-modal" hidden role="dialog" aria-modal="true"
     aria-labelledby="pv-choice-title" aria-describedby="pv-choice-help">
    <div class="admin-modal__head">
        <h2 class="admin-modal__title" id="pv-choice-title">Nouveau procès-verbal</h2>
        <p class="admin-tiny admin-muted">Étape 1 sur 2 — choisissez la promotion concernée.</p>
    </div>

    <form method="POST" action="{{ $prepareRoute }}" data-pv-choice-form>
        @csrf
        <div class="admin-modal__body">
            <p class="admin-tiny admin-muted" id="pv-choice-help">
                Le PV est toujours annuel : choisissez la filière, saisissez l'année au format AAAA-AAAA puis le niveau. Les années déjà connues sont proposées, mais une année ancienne reste acceptable.
            </p>

            <div class="admin-form-grid">
                <div class="admin-field">
                    <label class="admin-field__label" for="pv-choice-filiere">Filière</label>
                    <select class="admin-select" id="pv-choice-filiere" name="filiere_id" data-pv-choice-filiere required>
                        <option value="">Choisir une filière</option>
                        @foreach ($filieres as $filiere)
                            @if ($allowedIds === null || $allowedIds->contains((int) $filiere['id']))
                                <option value="{{ $filiere['id'] }}">{{ $filiere['label'] }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div class="admin-field">
                    <label class="admin-field__label" for="pv-choice-annee">Année académique</label>
                    <input class="admin-input" type="text" id="pv-choice-annee" name="annee"
                           data-pv-choice-annee list="pv-choice-annees" pattern="[0-9]{4}-[0-9]{4}"
                           maxlength="9" placeholder="1996-1997" autocomplete="off" required>
                    <datalist id="pv-choice-annees">
                        @foreach ($annees as $annee)
                            <option value="{{ $annee }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <div class="admin-field">
                    <label class="admin-field__label" for="pv-choice-niveau">Niveau</label>
                    <select class="admin-select" id="pv-choice-niveau" name="niveau" data-pv-choice-niveau required>
                        <option value="">Choisir un niveau</option>
                        @foreach ($niveaux as $niveau)
                            <option value="{{ $niveau }}">{{ $niveau }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="admin-modal__footer">
            <x-ui.btn variant="secondary" type="button" data-overlay-close>Annuler</x-ui.btn>
            <x-ui.btn variant="primary" type="submit" data-pv-choice-submit disabled>
                Continuer
            </x-ui.btn>
        </div>
    </form>
</div>

@pushOnce('scripts', 'pv-choice-modal')
    <script>
        (function () {
            var form = document.querySelector('[data-pv-choice-form]');

            if (!form) {
                return;
            }

            var annee = form.querySelector('[data-pv-choice-annee]');
            var submit = form.querySelector('[data-pv-choice-submit]');

            function refresh() {
                var value = annee.value.trim();
                var correspondance = /^([0-9]{4})-([0-9]{4})$/.exec(value);
                var invalide = value !== ''
                    && (!correspondance || Number(correspondance[2]) !== Number(correspondance[1]) + 1);

                annee.setCustomValidity(invalide
                    ? 'Utilisez une année consécutive au format AAAA-AAAA.'
                    : '');

                submit.disabled = !form.checkValidity();
            }

            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endpushOnce
