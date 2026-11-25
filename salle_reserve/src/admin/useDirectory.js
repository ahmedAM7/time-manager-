import { useEffect, useState } from 'react';
import { request } from '../api';

// Both directories accept a partial search and return ten rows plus pagination metadata.
export default function useDirectory(endpoint, onExpired) {
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [revision, setRevision] = useState(0);
    const [list, setList] = useState(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({ page, per_page: 10 });
        if (search) params.set('search', search);
        setList(null);
        setFailed(false);
        request(`${endpoint}?${params}`, { signal: controller.signal }).then(data => {
            if (controller.signal.aborted) return;
            if (page > data.pagination.last_page) setPage(data.pagination.last_page);
            else setList(data);
        }).catch(error => {
            if (controller.signal.aborted) return;
            if (error.status === 401) onExpired();
            else setFailed(true);
        });
        return () => controller.abort();
    }, [endpoint, page, search, revision, onExpired]);

    return { list, failed, page, setPage, apply(term) { setSearch(term.trim()); setPage(1); }, refresh() { setRevision(n => n + 1); } };
}
