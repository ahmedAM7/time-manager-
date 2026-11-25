import { useEffect, useRef, useState } from 'react';
import { request } from '../api';
import { canManage } from './reservationAccess';

export default function ReservationCancellation({ booking, onBack, onSaved, onExpired }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const mounted = useRef(false);
    useEffect(() => { mounted.current = true; return () => { mounted.current = false; }; }, []);
    useEffect(() => {
        if (!error) return;
        const timer = setTimeout(() => setError(null), 6000);
        return () => clearTimeout(timer);
    }, [error]);
    async function confirm() {
        if (busy || !canManage(booking)) return;
        setBusy(true); setError(null);
        try {
            const data = await request(`/api/reservations/${booking.id}/cancel`, { method: 'PATCH' });
            if (mounted.current) onSaved(data.message);
        } catch (err) {
            if (!mounted.current) return;
            if (err.status === 401) { onExpired(); return; }
            setError({ text: err.fields?.reservation?.[0] || ([403, 404, 422].includes(err.status) ? err.message : 'Annulation impossible. Veuillez réessayer.') });
        } finally { if (mounted.current) setBusy(false); }
    }
    return <section className="agenda-panel rooms rooms-confirm" aria-labelledby="cancel-title">
        <h2 id="cancel-title">Annuler cette réservation ?</h2>
        <p><strong>{booking.cours.nom}</strong> · {booking.salle.nom} · {booking.enseignant.prenom} {booking.enseignant.nom}</p>
        <p>{booking.date.split('-').reverse().join('/')} · {booking.heure_debut.slice(0, 5)} – {booking.heure_fin.slice(0, 5)} (heure de Casablanca)</p>
        <p>Le créneau sera libéré. La réservation restera dans l’historique des annulations.</p>
        {error && <div role="alert" className="rooms-toast">{error.text}<button onClick={() => setError(null)} aria-label="Fermer le message">×</button></div>}
        <div className="rooms-buttons"><button autoFocus disabled={busy} onClick={onBack}>Retour à la liste</button>
            <button disabled={busy} onClick={confirm}>{busy ? 'Annulation…' : 'Confirmer l’annulation'}</button></div>
    </section>;
}
