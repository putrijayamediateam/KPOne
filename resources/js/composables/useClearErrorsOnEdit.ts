import { watch } from 'vue';

type EditableForm = {
    data: () => object;
    errors: Partial<Record<string, string>>;
    clearErrors: (...fields: never[]) => unknown;
};

/**
 * Page review (owner, 4 Dec 2026): a field's message disappears as soon as the field is changed, not only on the
 * next save. Nested keys such as `identifiers.0.value` clear with their top-level field. An update in which the
 * messages themselves changed (a save that tidies a value while it sets messages) clears nothing.
 */
export function useClearErrorsOnEdit(form: EditableForm): void {
    const snapshot = () =>
        Object.fromEntries(
            Object.entries(form.data()).map(([key, value]) => [
                key,
                JSON.stringify(value),
            ]),
        ) as Record<string, string>;
    let previous = snapshot();
    let previousErrors = JSON.stringify(form.errors);

    watch(
        () => [form.data(), form.errors],
        () => {
            const current = snapshot();
            const changed = Object.keys(current).filter(
                (key) => current[key] !== previous[key],
            );
            previous = current;

            if (JSON.stringify(form.errors) !== previousErrors) {
                previousErrors = JSON.stringify(form.errors);

                return;
            }

            const stale = Object.keys(form.errors).filter((error) =>
                changed.some(
                    (key) => error === key || error.startsWith(`${key}.`),
                ),
            );

            if (stale.length) {
                form.clearErrors(...(stale as never[]));
            }
        },
        { deep: true },
    );
}
