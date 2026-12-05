<?php
/** Shared prescription form and serialization for existing CareStash storage. */
function csRxFieldValid(string $value): bool
{
    return $value !== '' && $value !== '-' && strlen($value) <= 500
        && !preg_match('/[\r\n\x00—–]|\s-\s/u', $value)
        && preg_match('//u', $value) === 1;
}

function csRxLabel(string $diagnosis): string
{
    $label = trim(preg_replace('/[\[\]\r\n]+/u', ' ', $diagnosis) ?? '');
    return $label !== '' ? $label : 'General';
}

function csRxFromPost(array $post, string $diagnosis): string
{
    $rows = $post['rx'] ?? [];
    if (!is_array($rows) || count($rows) > 50) {
        throw new InvalidArgumentException('Invalid prescription list (maximum 50 items).');
    }
    $lines = [];
    foreach ($rows as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Invalid prescription entry.');
        $values = [];
        foreach (['medication', 'dosage', 'interval', 'duration'] as $key) {
            $value = $row[$key] ?? '';
            if (!is_string($value)) throw new InvalidArgumentException('Invalid prescription field.');
            $values[] = trim($value);
        }
        if ($values === ['', '', '', '']) continue;
        foreach ($values as $value) {
            if (!csRxFieldValid($value)) {
                throw new InvalidArgumentException('Complete medication, dosage, interval and duration for every prescription. Do not use dash separators or line breaks inside fields.');
            }
        }
        if (str_starts_with($values[0], '[')) throw new InvalidArgumentException('Medication name cannot start with a bracket.');
        $lines[] = '[' . csRxLabel($diagnosis) . '] ' . implode(' — ', $values);
    }
    return implode("\n", $lines);
}

function csRxCompleteLine(string $line): bool
{
    if (preg_match('/^\[([^\]]+)\]\s*(.+)$/u', $line, $m)) $line = $m[2];
    $parts = preg_split('/\s*(?:—|–|\s-\s)\s*/u', $line);
    return is_array($parts) && count($parts) === 4 && count(array_filter(array_map('trim', $parts), 'csRxFieldValid')) === 4;
}

function csRenderRxFields(array $rows = []): void
{
    $fields = ['medication'=>'Medication name', 'dosage'=>'Dosage', 'interval'=>'Interval / Frequency', 'duration'=>'Duration'];
    $rows = array_values(array_slice($rows, 0, 50));
    if (!$rows) $rows = [[]];
    ?>
    <section class="border rounded p-3 mt-2" data-cs-rx>
        <h3 class="h5 mb-1">Prescriptions for this visit</h3>
        <p class="small text-muted mb-3">Optional. Complete all four fields for each medication, or leave the row empty.</p>
        <div data-rx-rows>
            <?php foreach ($rows as $i => $row): ?>
            <div class="row g-2 align-items-end mb-3" data-rx-row>
                <?php foreach ($fields as $key => $label): ?>
                <div class="col-sm-6 col-xl">
                    <label class="form-label small fw-semibold"><?= htmlspecialchars($label) ?>
                    <input class="form-control" type="text" maxlength="500" name="rx[<?= $i ?>][<?= $key ?>]" value="<?= htmlspecialchars(is_array($row) && is_string($row[$key] ?? null) ? $row[$key] : '', ENT_QUOTES, 'UTF-8') ?>"></label>
                </div>
                <?php endforeach; ?>
                <div class="col-auto"><button class="btn btn-outline-danger" type="button" data-rx-remove>Remove</button></div>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-outline-success" data-rx-add>+ Add medication</button>
        <p class="form-text mb-0">New prescriptions are saved with the clinical record. Enter only clinician-authorized details.</p>
    </section>
    <script>
    (() => {
        const root = document.currentScript.previousElementSibling;
        const list = root.querySelector('[data-rx-rows]');
        const template = list.firstElementChild.cloneNode(true);
        let next = list.children.length;
        root.querySelector('[data-rx-add]').addEventListener('click', () => {
            if (list.children.length >= 50) return;
            const row = template.cloneNode(true);
            row.querySelectorAll('input').forEach(input => {
                input.name = input.name.replace(/rx\[\d+\]/, 'rx[' + next + ']');
                input.value = '';
            });
            next++;
            list.appendChild(row);
            row.querySelector('input').focus();
        });
        list.addEventListener('click', event => {
            const button = event.target.closest('[data-rx-remove]');
            if (!button) return;
            const row = button.closest('[data-rx-row]');
            if (list.children.length === 1) row.querySelectorAll('input').forEach(input => input.value = '');
            else row.remove();
        });
        const form = root.closest('form');
        form.addEventListener('submit', event => {
            for (const row of list.querySelectorAll('[data-rx-row]')) {
                const inputs = [...row.querySelectorAll('input')];
                const values = inputs.map(input => input.value.trim());
                if (values.some(Boolean) && values.some(value => !value || value === '-' || /[—–\r\n]|\s-\s/.test(value))) {
                    event.preventDefault();
                    alert('Complete all four prescription fields. Do not enter dash separators inside a field.');
                    (inputs.find(input => !input.value.trim()) || inputs[0]).focus();
                    return;
                }
            }
        });
    })();
    </script>
    <?php
}
