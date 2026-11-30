import { useState } from 'react';
import useReservationPage, { ReservationPages } from './useReservationPage';
import ReservationForm from './ReservationForm';
import ReservationCancellation from './ReservationCancellation';
import { canManage, casablancaMinute, reservationStatusLabel } from './reservationAccess';

export default function AdminSchedule({ day, today, onExpired, onHistory, onSaved, own = false, readOnly = false }) {
    const [action, setAction] = useState(null);
    const [status, setStatus] = useState('');
    const { page, setPage, result, failed, retry } = useReservationPage({ day, status: day ? 'confirmee' : status, onExpired, endpoint: own ? '/api/mes-reservations' : '/api/reservations' });
    const views = { '': 'Toutes les réservations', confirmee: 'Réservations confirmées', annulee: 'Réservations annulées' };

    const total = result?.pagination.total;
    const emptyMessage = day ? 'Aucune réservation confirmée aujourd’hui.'
        : status === 'annulee' ? 'Aucune réservation annulée.'
        : readOnly && !status && total === 0 ? 'Aucune réservation enregistrée.' : 'Aucune réservation à afficher.';
    const now = casablancaMinute();
    function back() { setAction(null); retry(); }
    function saved(message) { onSaved(message); back(); }
    if (!readOnly && action) {
        if (!canManage(action.booking, now)) return <section className="agenda-panel rooms rooms-confirm"><p>Cette réservation a déjà commencé.</p><button onClick={back}>Retour à la liste</button></section>;
        if (action.type === 'edit') return <ReservationForm today={today} reservation={action.booking} teacherProfile={own ? action.booking.enseignant : undefined} onCancel={back} onSaved={saved} onExpired={onExpired} />;
        if (action.type === 'cancel') return <ReservationCancellation booking={action.booking} onBack={back} onSaved={saved} onExpired={onExpired} />;
    }
    return <section className="agenda-panel" aria-labelledby="agenda-title">
        <header className="agenda-panel-head">
            <div><span className="admin-kicker">{day ? 'PLANNING QUOTIDIEN' : 'REGISTRE DES SALLES'}</span>
                <h2 id="agenda-title">{day ? 'Réservations du jour' : own && !status ? 'Mes réservations' : views[status]}</h2></div>
            {day && total != null && <span className="agenda-count">{total} confirmée{total > 1 ? 's' : ''}</span>}
        </header>
        {!day && <div className="agenda-views" role="group" aria-label="Sections des réservations">
            {Object.entries(views).map(([value, label]) => <button key={value} aria-pressed={status === value}
                onClick={() => { setPage(1); setStatus(value); }}>{label}</button>)}
        </div>}
        {failed ? <div className="agenda-state"><p role="alert">Impossible de charger les réservations.</p>
            <button onClick={retry}>Réessayer</button></div>
        : !result ? <p className="agenda-state" role="status">Chargement des réservations…</p>
        : !result.reservations.length ? <p className="agenda-state">{emptyMessage}</p>
        : <table className="agenda-table" aria-labelledby="agenda-title"><thead><tr>
            {!day && <th>Date</th>}<th>Horaire</th><th>Salle</th><th>Cours</th><th>Enseignant</th>{!day && <th>Statut</th>}{!readOnly && <th>Actions</th>}
        </tr></thead><tbody>{result.reservations.map(r => <tr key={r.id}>
            {!day && <td data-label="Date">{r.date.split('-').reverse().join('/')}</td>}
            <td data-label="Horaire" className="agenda-time">{r.heure_debut.slice(0, 5)} – {r.heure_fin.slice(0, 5)}</td>
            <td data-label="Salle">{r.salle.nom}</td><td data-label="Cours">{r.cours.nom}</td>
            <td data-label="Enseignant">{r.enseignant.prenom} {r.enseignant.nom}</td>
            {!day && <td data-label="Statut">{reservationStatusLabel(r, now)}</td>}
            {!readOnly && <td data-label="Actions">{canManage(r, now) ? <div className="rooms-buttons">
                <button className="agenda-link" onClick={() => { if (canManage(r)) setAction({ type: 'edit', booking: r }); }}>Modifier</button>
                <button className="agenda-link" onClick={() => { if (canManage(r)) setAction({ type: 'cancel', booking: r }); }}>Annuler</button>
            </div> : 'Lecture seule'}</td>}
        </tr>)}</tbody></table>}
        <ReservationPages page={page} last={result?.pagination.last_page} setPage={setPage} />
        {day && onHistory && <footer><button className="agenda-link" onClick={onHistory}>Voir toutes les réservations <span aria-hidden="true">→</span></button></footer>}
    </section>;
}
