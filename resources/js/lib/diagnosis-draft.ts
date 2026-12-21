export type DiagnosisDraft = {
    diagnosis_text: string;
    diagnosis_code: string;
    code_system: string;
    is_primary: boolean;
};

export const appendPresetDiagnosis = (
    rows: DiagnosisDraft[],
    name: string,
    code: string | null = null,
    codeSystem = 'ICD-10',
): DiagnosisDraft[] => {
    // Diagnosis design A (owner, 21 Dec 2026): a one-tap chip never adds the same diagnosis twice.
    const same = (row: DiagnosisDraft) =>
        row.diagnosis_text.trim().toLowerCase() === name.trim().toLowerCase();

    if (rows.length >= 20 || rows.some(same)) {
        return rows;
    }

    return [
        ...rows,
        {
            diagnosis_text: name,
            diagnosis_code: code ?? '',
            code_system: code ? codeSystem : '',
            is_primary: rows.length === 0,
        },
    ];
};
