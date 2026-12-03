import { ref } from 'vue';

// Iris (docs/agents/AI-CHATBOX-DESIGN.md section 0.8): one panel for the whole app. The rail button, the small-screen top-bar
// button and ⌘J / Ctrl+J all open the same panel; a page may open it with a question already typed (never sent by itself).
const open = ref(false);
const draft = ref<string | null>(null);

export function useIris() {
    const openIris = (question?: string) => {
        if (question) {
            draft.value = question;
        }

        open.value = true;
    };
    const toggleIris = () => {
        open.value = !open.value;
    };

    return { open, draft, openIris, toggleIris };
}
