---
paths:
  - resources/js/components/shell/PageContainer.vue
  - 'resources/js/components/shell/**'
---

# Shell

## Desktop content starts beside the sidebar, it is not centred
From lg the PageContainer is left-aligned (`lg:ml-0`) with a 40px gutter, 56px from 2xl, and its max-widths grow by 16px at 2xl to keep the content measure. The owner found the centred column ugly on wide screens (a 280px void between sidebar and page at 1920px, 470px at 2560px), so do not bring `mx-auto` back for desktop. Phones and tablets stay centred. Page↔aside gaps are `xl:gap-10`, the settings nav↔panel gap `md:gap-10`.

## The Test tag stays beside every wordmark; raise TEST_PHASE after a data reset
While Manteion is a test version on the owner's home server (decided 2026-12-01), TestTag sits beside the name everywhere it appears: welcome page, GuestLayout, sidebar, rail, phone top bar of root pages. A new header or wordmark gets it too; it is never dismissible. The dismissible AlphaNotice stores the test phase in its cookie for 30 days (config app.test_phase / TEST_PHASE, started at 2); raise the phase after a database reset or other big change so everyone sees the notice again. "Report a problem" (ProblemReportDialog, opened via problemReportState) is mounted once in AppLayout.
