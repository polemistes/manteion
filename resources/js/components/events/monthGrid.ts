import { addDays, isoWeekday, isoWeekOfDay } from '@/lib/dates';

export interface MonthGridWeek {
    week: number;
    days: { key: string; day: number; inMonth: boolean }[];
}

/**
 * A month (YYYY-MM) as whole ISO weeks, Monday first, with week numbers:
 * the grid of the events aside's month and of the everyone list's date
 * picker.
 */
export function monthGrid(month: string): MonthGridWeek[] {
    const first = `${month}-01`;
    const start = addDays(first, 1 - isoWeekday(first));
    const result: MonthGridWeek[] = [];
    let cursor = start;

    while (result.length < 6) {
        const days = Array.from({ length: 7 }, (_, index) => {
            const key = addDays(cursor, index);

            return {
                key,
                day: Number(key.slice(8)),
                inMonth: key.startsWith(month),
            };
        });

        result.push({ week: isoWeekOfDay(cursor), days });
        cursor = addDays(cursor, 7);

        if (!cursor.startsWith(month)) {
            break;
        }
    }

    return result;
}

/** Monday to Sunday, narrow ("M", "T" …), in the given Intl locale. */
export function narrowWeekdays(intlLocale: string): string[] {
    return Array.from({ length: 7 }, (_, index) =>
        new Intl.DateTimeFormat(intlLocale, {
            weekday: 'narrow',
            timeZone: 'UTC',
        }).format(new Date(Date.UTC(2024, 0, 1 + index))),
    );
}

/** The first day (YYYY-MM-DD) of the month `offset` months from `month`. */
export function monthOffset(month: string, offset: number): string {
    const [year, monthNumber] = month.split('-').map(Number);
    const date = new Date(Date.UTC(year, monthNumber - 1 + offset, 1));

    return date.toISOString().slice(0, 10);
}
