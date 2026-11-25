import { useEffect, useState } from 'react';
import { request } from '../api';

export default function useReservationPage({ day, status, onExpired, endpoint = '/api/reservations' }) {
    const [page, setPage] = useState(1);
    const [attempt, setAttempt] = useState(0);
    const [response, setResponse] = useState(null);
    const params = new URLSearchParams({ page, per_page: 10 });
    if (day) { params.set('start_date', day); params.set('end_date', day); }
    if (status) params.set('statut', status);
    const query = params.toString();

    useEffect(() => {
        const controller = new AbortController();
        request(`${endpoint}?${query}`, { signal: controller.signal }).then(data => {
            if (controller.signal.aborted) return;
            if (page > data.pagination.last_page) setPage(data.pagination.last_page);
            else setResponse({ query, attempt, data });
        }).catch(error => {
            if (controller.signal.aborted) return;
            if (error.status === 401) onExpired();
            else setResponse({ query, attempt, failed: true });
        });
        return () => controller.abort();
    }, [query, page, attempt, onExpired, endpoint]);

    const current = response?.query === query && response.attempt === attempt ? response : null;
    return { result: current?.data, failed: current?.failed, page, setPage, retry: () => setAttempt(n => n + 1) };
}

export function ReservationPages({ page, last, setPage }) {
    if (!(last > 1)) return null;
    return <nav className="agenda-pagination" aria-label="Pagination des réservations">
        <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</button>
        <span>Page {page} sur {last}</span>
        <button disabled={page >= last} onClick={() => setPage(page + 1)}>Suivant</button>
    </nav>;
}
