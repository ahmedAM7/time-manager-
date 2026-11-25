import { useEffect, useState } from 'react';
import { request } from '../api';

// Calendar arithmetic on date-only strings; browser timezone and clock changes do not affect the range.
export function addDay(date, delta) {
    const d = new Date(`${date}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + delta);
    return d.toISOString().slice(0, 10);
}

export function mondayOf(date) {
    return addDay(date, -((new Date(`${date}T12:00:00Z`).getUTCDay() + 6) % 7));
}

export function useTimetableRange(start, end, onExpired) {
    const [events, setEvents] = useState(null);
    const [failed, setFailed] = useState(false);
    const [revision, setRevision] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        setFailed(false); setEvents(null);
        request(`/api/timetable?${new URLSearchParams({ start_date: start, end_date: end })}`, { signal: controller.signal })
            .then(data => { if (!controller.signal.aborted) setEvents(data.reservations); })
            .catch(err => {
                if (controller.signal.aborted) return;
                if (err.status === 401) onExpired();
                else setFailed(true);
            });
        return () => controller.abort();
    }, [start, end, revision, onExpired]);
    return { events, failed, retry: () => setRevision(n => n + 1) };
}
