import { useEffect, useRef, useState } from 'react';
import { request } from '../api';
import './AdminRooms.css';

const directories = [
    { key: 'salles', field: 'salle_id', label: 'Salle', more: 'Charger d’autres salles', eligible: r => r.statut === 'disponible', name: r => r.nom },
    { key: 'enseignants', field: 'enseignant_id', label: 'Enseignant', more: 'Charger d’autres enseignants', eligible: r => r.actif, name: r => `${r.prenom} ${r.nom}` },
    { key: 'cours', field: 'cours_id', label: 'Cours', more: 'Charger d’autres cours', eligible: () => true, name: r => r.nom },
];

function DirectorySelect({ directory, onExpired, issue, current }) {
    const { key, field, label, eligible, name, more } = directory;
    const [items, setItems] = useState([]);
    const [page, setPage] = useState(1);
    const [last, setLast] = useState(1);
    const [state, setState] = useState('loading');
    const [retry, setRetry] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        setState('loading');
        const params = new URLSearchParams({ page, per_page: 50 });
        if (key === 'salles') params.set('statut', 'disponible');
        request(`/api/${key}?${params}`, { signal: controller.signal }).then(data => {
            if (controller.signal.aborted) return;
            const next = data[key].filter(eligible);
            setItems(prev => page === 1 ? next : [...new Map([...prev, ...next].map(item => [item.id, item])).values()]);
            setLast(data.pagination.last_page);
            setState('ready');
        }).catch(err => {
            if (controller.signal.aborted) return;
            if (err.status === 401) onExpired();
            else setState('failed');
        });
        return () => controller.abort();
    }, [key, eligible, page, retry, onExpired]);

    return <div><label htmlFor={field}>{label}</label>
        <select id={field} name={field} defaultValue={current?.id ?? ''} required aria-invalid={!!issue} aria-describedby={issue ? `${field}-error` : undefined}>
            <option value="">{state === 'loading' && !items.length ? 'Chargement…' : 'Sélectionner…'}</option>
            {current && <option value={current.id}>{name(current)}{field === 'salle_id' && current.statut !== 'disponible' ? ' (indisponible)' : ''}</option>}
            {items.filter(r => r.id !== current?.id).map(r => <option key={r.id} value={r.id}>{name(r)}</option>)}
        </select>
        {issue && <small id={`${field}-error`}>{issue}</small>}
        {state === 'failed' && <p role="alert">Chargement impossible. <button type="button" onClick={() => setRetry(n => n + 1)}>Réessayer ({label})</button></p>}
        {state === 'ready' && !items.length && <p>Aucun choix disponible{page < last ? ' sur les pages chargées' : ''}.</p>}
        {page < last && state === 'ready' && <button type="button" onClick={() => setPage(n => n + 1)}>{more}</button>}
    </div>;
}

const timeFields = { date: 'Date', heure_debut: 'Heure de début', heure_fin: 'Heure de fin' };

export default function ReservationForm({ today, reservation, teacherProfile, onCancel, onSaved, onExpired }) {
    const title = reservation ? 'Modifier la réservation' : 'Nouvelle réservation';
    const current = { salle_id: reservation?.salle, enseignant_id: reservation?.enseignant, cours_id: reservation?.cours };
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState({});
    const [notice, setNotice] = useState(null);
    const mounted = useRef(false);
    useEffect(() => {
        mounted.current = true;
        return () => { mounted.current = false; };
    }, []);
    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);

    async function submit(event) {
        event.preventDefault();
        if (busy) return;
        const data = Object.fromEntries(new FormData(event.currentTarget));
        if (data.heure_fin <= data.heure_debut) {
            setErrors({ heure_fin: 'L’heure de fin doit suivre l’heure de début.' });
            return;
        }
        directories.forEach(({ field }) => { data[field] = Number(data[field]); });
        setBusy(true); setErrors({}); setNotice(null);
        try {
            const result = await request(reservation ? `/api/reservations/${reservation.id}` : '/api/reservations', {
                method: reservation ? 'PUT' : 'POST', body: JSON.stringify(data),
            });
            if (mounted.current) onSaved(result.message);
        } catch (err) {
            if (!mounted.current) return;
            if (err.status === 401) { onExpired(); return; }
            if (err.status === 422) setErrors(Object.fromEntries(Object.entries(err.fields || {}).map(([field, messages]) => [field, messages[0]])));
            setNotice({ text: err.fields?.reservation?.[0] || (err.status === 422 ? 'Veuillez vérifier les champs signalés.' : err.status === 403 ? 'Action non autorisée.' : err.status === 404 ? 'Cette réservation est introuvable.' : 'Enregistrement impossible. Veuillez réessayer.') });
        } finally { if (mounted.current) setBusy(false); }
    }

    return <section className="agenda-panel rooms reservation-create" aria-label={title}>
        {notice && <div role="alert" className="rooms-toast">{notice.text}<button onClick={() => setNotice(null)} aria-label="Fermer le message">×</button></div>}
        <form className="rooms-form" onSubmit={submit}><fieldset disabled={busy}>
            <legend>{title}</legend><p>Les réservations doivent commencer à 08 h 15 au plus tôt et se terminer à 18 h 15 au plus tard (heure de Casablanca).</p>
            {directories.map(directory => teacherProfile && directory.field === 'enseignant_id' ?
                <div key={directory.key}><span>Enseignant : {teacherProfile.prenom} {teacherProfile.nom}</span>
                    <input type="hidden" name="enseignant_id" value={teacherProfile.id} />
                    {errors.enseignant_id && <small role="alert">{errors.enseignant_id}</small>}</div> :
                <DirectorySelect key={directory.key} directory={directory} onExpired={onExpired} current={current[directory.field]} issue={errors[directory.field]} />)}
            {Object.entries(timeFields).map(([key, label]) => <div key={key}><label htmlFor={key}>{label}</label>
                <input id={key} name={key} type={key === 'date' ? 'date' : 'time'} required min={key === 'date' ? today : '08:15'} max={key === 'date' ? undefined : '18:15'}
                    defaultValue={key === 'date' ? reservation?.date ?? today : reservation?.[key].slice(0, 5)} aria-invalid={!!errors[key]} aria-describedby={errors[key] ? `${key}-error` : undefined} />
                {errors[key] && <small id={`${key}-error`}>{errors[key]}</small>}</div>)}
            <div className="rooms-buttons"><button className="primary">{busy ? 'Enregistrement…' : reservation ? 'Enregistrer les modifications' : 'Créer la réservation'}</button>
                <button type="button" onClick={onCancel}>Annuler</button></div>
        </fieldset></form>
    </section>;
}
