import { ref } from 'vue';

/**
 * Whether the "Report a problem" dialog is open. AppLayout holds the one
 * dialog; the Settings list and the test notice open it from anywhere.
 */
export const problemReportOpen = ref(false);

export function openProblemReport(): void {
    problemReportOpen.value = true;
}
