import { useI18n } from 'vue-i18n';
import type { EventSummary } from '@/events';
import { useDates } from '@/lib/dates';

export interface FeedSection {
    key: string;
    title: string | null;
    meta?: string;
    events: EventSummary[];
}

/**
 * The day headings of a list ordered by time, shared by both event lists:
 * today, tomorrow, this week, next week, then by month. Events must come
 * soonest first; each heading takes the run of events under it.
 */
export function useFeedSections(): (events: EventSummary[]) => FeedSection[] {
    const { t } = useI18n();
    const dates = useDates();

    return (events: EventSummary[]): FeedSection[] => {
        const result: FeedSection[] = [];
        const thisMonth = dates.todayKey().slice(0, 7);
        const heading = (text: string) =>
            text.charAt(0).toUpperCase() + text.slice(1);

        for (const event of events) {
            const section = dates.section(event.starts_at);
            const dayKey = dates.dayKey(event.starts_at);
            let key: string;
            let title: string;
            let meta: string | undefined;

            if (section === 'today') {
                key = 'today';
                title = t('events.index.today');
                meta = dates.longDate(event.starts_at);
            } else if (dates.daysFromToday(event.starts_at) === 1) {
                // Its own heading: on a Sunday, tomorrow is already "next
                // week".
                key = 'tomorrow';
                title = t('dates.tomorrow');
                meta = dates.longDate(event.starts_at);
            } else if (section === 'thisWeek') {
                key = 'week';
                title = t('events.index.thisWeek');
            } else if (section === 'nextWeek') {
                key = 'nextWeek';
                title = t('events.index.nextWeek');
            } else {
                key = dayKey.slice(0, 7);

                if (key === thisMonth) {
                    title = t('events.index.laterIn', {
                        month: dates.monthName(event.starts_at),
                    });
                } else {
                    title = heading(
                        key.slice(0, 4) === thisMonth.slice(0, 4)
                            ? dates.monthName(event.starts_at)
                            : dates.monthYear(event.starts_at),
                    );
                }
            }

            const last = result[result.length - 1];

            if (last && last.key === key) {
                last.events.push(event);
            } else {
                result.push({ key, title, meta, events: [event] });
            }
        }

        return result;
    };
}
