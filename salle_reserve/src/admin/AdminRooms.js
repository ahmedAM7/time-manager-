import { useEffect, useState } from 'react';
import { request } from '../api';
import { SearchInput } from '../Icon';
import './AdminRooms.css';

const statuses = { disponible: 'Disponible', maintenance: 'En maintenance', inactive: 'Inactive' };
const emptyFilters = { search: '', statut: '', min_capacite: '' };
const blankRoom = { nom: '', capacite: '', localisation: '', statut: 'disponible' };
const statusOptions = Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>);

function RoomEditor({ room, onCancel, onSave, busy, fields }) {
    const [values, setValues] = useState(room || blankRoom);
    const bind = key => ({ value: values[key], onChange: e => setValues({ ...values, [key]: e.target.value }),
        'aria-invalid': fields.includes(key) || undefined });
    return <form className="rooms-form" onSubmit={e => {
        e.preventDefault();
        onSave({ nom: values.nom.trim(), localisation: values.localisation.trim(), capacite: Number(values.capacite), statut: values.statut });
    }}>
        <fieldset disabled={busy}><legend>{room ? `Modifier la salle ${room.nom}` : 'Ajouter une salle'}</legend>
            <label>Nom de la salle<input autoFocus required maxLength={100} pattern=".*\S.*" {...bind('nom')} /></label>
            <label>Localisation<input required maxLength={255} pattern=".*\S.*" {...bind('localisation')} /></label>
            <label>Capacité<input type="number" required min="1" max="4294967295" step="1" {...bind('capacite')} /></label>
            <label>Statut<select {...bind('statut')}>{statusOptions}</select></label>
            {fields.length > 0 && <p>Vérifiez les champs signalés{fields.includes('nom') ? ' et choisissez un nom de salle unique' : ''}.</p>}
            <div className="rooms-buttons"><button className="primary">{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
                <button type="button" onClick={onCancel}>Annuler</button></div>
        </fieldset>
    </form>;
}

export default function AdminRooms({ onExpired, readOnly = false }) {
    const [draft, setDraft] = useState(emptyFilters);
    const [filters, setFilters] = useState(emptyFilters);
    const [page, setPage] = useState(1);
    const [reload, setReload] = useState(0);
    const [result, setResult] = useState(null);
    const [failed, setFailed] = useState(false);
    const [action, setAction] = useState(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState(null);
    const [fields, setFields] = useState([]);

    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({ page, per_page: 10 });
        Object.entries(filters).forEach(([key, value]) => { if (value.trim()) params.set(key, value.trim()); });
        setResult(null);
        setFailed(false);
        request(`/api/salles?${params}`, { signal: controller.signal }).then(data => {
            if (controller.signal.aborted) return;
            if (page > data.pagination.last_page) setPage(data.pagination.last_page);
            else setResult(data);
        }).catch(error => {
            if (controller.signal.aborted) return;
            if (error.status === 401) onExpired();
            else setFailed(true);
        });
        return () => controller.abort();
    }, [filters, page, reload, onExpired]);

    function begin(type, room) {
        setFields([]);
        setNotice(null);
        setAction({ type, room });
    }

    async function submit(values) {
        if (busy) return;
        const { type, room } = action;
        setBusy(true);
        setFields([]);
        try {
            const path = room ? `/api/salles/${room.id}` : '/api/salles';
            const options = type === 'delete' ? { method: 'DELETE' } : { method: room ? 'PUT' : 'POST', body: JSON.stringify(values) };
            const data = await request(path, options);
            setNotice({ text: data.message });
            setAction(null);
            setReload(n => n + 1);
        } catch (error) {
            if (error.status === 401) { onExpired(); return; }
            if (error.status === 422) setFields(Object.keys(error.fields || {}));
            const text = error.status === 409 || error.status === 403 ? error.message :
                error.status === 422 ? 'Les informations de la salle ne sont pas valides.' :
                error.status === 404 ? 'Cette salle est introuvable.' : 'Impossible de terminer cette action. Veuillez réessayer.';
            setNotice({ text, error: true });
            if (error.status === 404 || (type === 'delete' && error.status === 409)) {
                setAction(null);
                setReload(n => n + 1);
            }
        } finally { setBusy(false); }
    }

    return <section className="agenda-panel rooms" aria-label="Gestion des salles">
        {notice && <div className="rooms-toast" role={notice.error ? 'alert' : 'status'}>{notice.text}
            <button type="button" aria-label="Fermer le message" onClick={() => setNotice(null)}>×</button></div>}
        {action ? (action.type === 'delete' ? <div className="rooms-confirm">
            <h2>Supprimer la salle {action.room.nom} ?</h2><p>Cette suppression est définitive.</p>
            <div className="rooms-buttons"><button autoFocus disabled={busy} onClick={() => setAction(null)}>Annuler</button>
                <button disabled={busy} onClick={() => submit()}>Confirmer la suppression</button></div></div> :
            <RoomEditor room={action.room} busy={busy} fields={fields} onSave={submit} onCancel={() => setAction(null)} />) : <>
            <header className="agenda-panel-head"><div><span className="admin-kicker">GESTION DES ESPACES</span><h2>Liste des salles</h2></div>
                {!readOnly && <button className="primary" onClick={() => begin('create')}>+ Ajouter une salle</button>}</header>
            <form className="rooms-filters" onSubmit={e => { e.preventDefault(); setFilters({ ...draft }); setPage(1); }}>
                <label>Nom ou localisation<SearchInput maxLength={255} value={draft.search} onChange={e => setDraft({ ...draft, search: e.target.value })} /></label>
                <label>Statut<select value={draft.statut} onChange={e => setDraft({ ...draft, statut: e.target.value })}><option value="">Tous</option>{statusOptions}</select></label>
                <label>Capacité minimale<input type="number" min="1" max="4294967295" step="1" value={draft.min_capacite} onChange={e => setDraft({ ...draft, min_capacite: e.target.value })} /></label>
                <div className="rooms-buttons"><button>Rechercher</button><button type="button" onClick={() => { setDraft(emptyFilters); setFilters(emptyFilters); setPage(1); }}>Réinitialiser</button></div>
            </form>
            {failed ? <div className="agenda-state"><p role="alert">Impossible de charger les salles.</p><button onClick={() => setReload(n => n + 1)}>Réessayer</button></div> :
                !result ? <p className="agenda-state" role="status">Chargement des salles…</p> :
                !result.salles.length ? <p className="agenda-state">Aucune salle trouvée.</p> : <>
                    <table className="agenda-table" aria-label="Salles"><thead><tr>{['Nom', 'Localisation', 'Capacité', 'Statut', ...(!readOnly ? ['Actions'] : [])].map(label => <th key={label}>{label}</th>)}</tr></thead>
                        <tbody>{result.salles.map(room => <tr key={room.id}><td data-label="Nom">{room.nom}</td><td data-label="Localisation">{room.localisation}</td>
                            <td data-label="Capacité">{room.capacite}</td><td data-label="Statut">{statuses[room.statut]}</td>{!readOnly && <td data-label="Actions"><div className="rooms-buttons">
                                <button aria-label={`Modifier ${room.nom}`} onClick={() => begin('edit', room)}>Modifier</button>
                                <button aria-label={`Supprimer ${room.nom}`} onClick={() => begin('delete', room)}>Supprimer</button>
                            </div></td>}</tr>)}</tbody></table>
                    {result.pagination.last_page > 1 && <nav className="agenda-pagination" aria-label="Pagination des salles">
                        <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</button><span>Page {page} sur {result.pagination.last_page}</span>
                        <button disabled={page >= result.pagination.last_page} onClick={() => setPage(page + 1)}>Suivant</button></nav>}
                </>}
        </>}
    </section>;
}
