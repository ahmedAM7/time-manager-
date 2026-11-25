import { useEffect, useState } from 'react';
import { request } from '../api';
import ReservationForm from '../admin/ReservationForm';

export default function TeacherCreate({ today, onCancel, onSaved, onExpired }) {
    const [result, setResult] = useState(null);
    const [failed, setFailed] = useState(false);
    const [retry, setRetry] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        setFailed(false);
        request('/api/mon-profil-enseignant', { signal: controller.signal }).then(data => {
            if (!controller.signal.aborted) setResult(data);
        }).catch(error => {
            if (controller.signal.aborted) return;
            if (error.status === 401) onExpired(); else setFailed(true);
        });
        return () => controller.abort();
    }, [onExpired, retry]);
    if (failed) return <section className="agenda-panel"><div className="agenda-state"><p role="alert">Impossible de charger votre profil.</p><button onClick={() => setRetry(n => n + 1)}>Réessayer</button> <button onClick={onCancel}>Retour</button></div></section>;
    if (!result) return <p className="agenda-state" role="status">Chargement de votre profil…</p>;
    if (!result.enseignant || !result.enseignant.actif) return <section className="agenda-panel"><div className="agenda-state">
        <p>Votre compte doit être lié à un profil enseignant actif pour créer une réservation. Contactez un administrateur.</p><button onClick={onCancel}>Retour</button>
    </div></section>;
    return <ReservationForm teacherProfile={result.enseignant} today={today} onCancel={onCancel} onSaved={onSaved} onExpired={onExpired} />;
}
