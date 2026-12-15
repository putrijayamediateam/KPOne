import { ref, watch } from 'vue';

export type PanelMedicineWarning = { key: string; rule: string; text: string };
export type PanelMedicineCheckLine = {
    key: string;
    medicine: string | null | undefined;
    quantity: string | number | null | undefined;
};

/**
 * PNL-MED-3: asks the server to check the medicines on screen against the visit Panel's medicine list, about 0.4 s
 * after the rows or quantities stop changing. Warnings only; nothing is saved. A failed check shows nothing.
 */
export function usePanelMedicineWarnings(
    url: () => string | null,
    lines: () => PanelMedicineCheckLine[],
    extra: () => Record<string, unknown> = () => ({}),
) {
    const warnings = ref<PanelMedicineWarning[]>([]);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let latest = 0;

    const run = async () => {
        const target = url();
        const body = lines()
            .filter(
                (l) =>
                    l.medicine &&
                    l.quantity !== '' &&
                    l.quantity !== null &&
                    Number(l.quantity) >= 0,
            )
            .map((l) => ({
                key: l.key,
                medicine: l.medicine,
                quantity: String(l.quantity),
            }));

        if (!target || body.length === 0) {
            warnings.value = [];

            return;
        }

        const id = ++latest;

        try {
            const response = await fetch(target, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.querySelector<HTMLMetaElement>(
                            'meta[name="csrf-token"]',
                        )?.content ?? '',
                },
                body: JSON.stringify({ ...extra(), lines: body }),
            });

            if (response.ok && id === latest) {
                warnings.value = (await response.json()).data ?? [];
            }
        } catch {
            // Warnings are a help, never a gate: a network error just shows none.
        }
    };

    watch(
        () => JSON.stringify(lines()),
        () => {
            clearTimeout(timer);

            if (typeof window !== 'undefined') {
                timer = setTimeout(run, 400);
            }
        },
        { immediate: true },
    );

    const forKey = (key: string) => warnings.value.filter((w) => w.key === key);

    return { warnings, forKey };
}
