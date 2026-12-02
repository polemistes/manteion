---
paths:
  - resources/js/components/shell/PageContainer.vue
  - 'resources/js/components/shell/**'
---

# Shell

## Desktop content starts beside the sidebar, it is not centred
From lg the PageContainer is left-aligned (`lg:ml-0`) with a 40px gutter, 56px from 2xl, and its max-widths grow by 16px at 2xl to keep the content measure. The owner found the centred column ugly on wide screens (a 280px void between sidebar and page at 1920px, 470px at 2560px), so do not bring `mx-auto` back for desktop. Phones and tablets stay centred. Page↔aside gaps are `xl:gap-10`, the settings nav↔panel gap `md:gap-10`.

## The alpha sign is on every screen; raise TEST_PHASE after a data reset
While Manteion is in alpha testing on the owner's home server (decided 2026-12-01), TestTag (Flaticon's free "Work in progress" road-works icon, resources/images/work-in-progress.png, which opens the alpha-test explanation; the owner chose it on 2026-12-02 and wants no AI-drawn icons; its licence requires Flaticon's credit, "Construction site icons created by Umeicon - Flaticon" (FlaticonCredit), in that dialog and on the Android app page, the app's download page; keep both as long as the icon is used) must be on screen at all times: beside the name on the welcome page, GuestLayout, privacy notice, sidebar and rail, and in every phone top bar (PageHeader root and pushed, the chat header, `floating` over the event photo). A new header, wordmark or phone bar gets it too; it is never dismissible. It is a button: keep it outside the wordmark's link. Inform, do not ask: the owner dropped the registration checkbox on 2026-12-02 ("not too bureaucratic"); registration shows a fixed notice instead. The dismissible AlphaNotice stores the test phase in its cookie for 30 days (config app.test_phase / TEST_PHASE, started at 2); raise the phase after a database reset or other big change so everyone sees the notice again. "Report a problem" (ProblemReportDialog, opened via problemReportState) is mounted once in AppLayout.
