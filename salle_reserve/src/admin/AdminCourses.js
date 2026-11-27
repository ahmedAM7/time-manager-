import { useEffect, useState } from 'react';
import { request } from '../api';
import { SearchInput } from '../Icon';
import useDirectory from './useDirectory';
import './AdminRooms.css';

const endpoint = '/api/cours';

function CourseForm({ course, busy, fields, onSave, onCancel }) {
    function submit(event) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        onSave({ nom: form.get('nom').trim(), description: form.get('description').trim() || null });
    }
    return <form className="rooms-form" onSubmit={submit}><fieldset disabled={busy}>
        <legend>{course ? `Modifier le cours « ${course.nom} »` : 'Ajouter un cours'}</legend>
        <label>Nom du cours<input name="nom" autoFocus required pattern=".*\S.*" maxLength={150}
            defaultValue={course?.nom || ''} aria-invalid={!!fields.nom} /></label>
        <label>Description (facultative)<textarea name="description" rows="4"
            defaultValue={course?.description || ''} aria-invalid={!!fields.description} /></label>
        {Object.keys(fields).length > 0 && <p>Vérifiez les champs signalés. Le nom est obligatoire et limité à 150 caractères.</p>}
        <div className="rooms-buttons"><button className="primary">{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
            <button type="button" onClick={onCancel}>Annuler</button></div>
    </fieldset></form>;
}

export default function AdminCourses({ onExpired, readOnly = false, ownCourses = false }) {
    const showActions = !readOnly || ownCourses;
    const canManage = course => !readOnly || (ownCourses && course.can_manage === true);
    const { list, failed, page, setPage, apply, refresh } = useDirectory(endpoint, onExpired);
    const [draft, setDraft] = useState('');
    const [action, setAction] = useState(null);
    const [fields, setFields] = useState({});
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);

    function begin(type, course) {
        setNotice(null); setFields({}); setAction({ type, course });
    }

    async function save(values) {
        if (busy) return;
        const { type, course } = action;
        setBusy(true); setFields({});
        try {
            const result = await request(course ? `${endpoint}/${course.id}` : endpoint, type === 'delete'
                ? { method: 'DELETE' } : { method: course ? 'PUT' : 'POST', body: JSON.stringify(values) });
            setNotice({ text: result.message }); setAction(null); refresh();
        } catch (err) {
            if (err.status === 401) { onExpired(); return; }
            if (err.status === 422) setFields(err.fields || {});
            const text = err.status === 422 ? 'Les informations du cours ne sont pas valides.' :
                err.status === 404 ? 'Ce cours est introuvable.' : [403, 409].includes(err.status) ? err.message : 'Action impossible. Veuillez réessayer.';
            setNotice({ error: true, text });
            if (err.status === 404 || err.status === 409) { setAction(null); refresh(); }
        } finally { setBusy(false); }
    }

    return <section className="rooms agenda-panel" aria-label="Gestion des cours">
        {notice && <div className="rooms-toast" role={notice.error ? 'alert' : 'status'}>{notice.text}
            <button aria-label="Fermer le message" onClick={() => setNotice(null)}>×</button></div>}
        {action?.type === 'delete' ? <div className="rooms-confirm"><h2>Supprimer le cours « {action.course.nom} » ?</h2>
            <p>Cette suppression est définitive.</p><div className="rooms-buttons">
                <button autoFocus disabled={busy} onClick={() => setAction(null)}>Annuler</button>
                <button disabled={busy} onClick={() => save()}>Confirmer la suppression</button></div></div> :
        action ? <CourseForm course={action.course} busy={busy} fields={fields} onSave={save} onCancel={() => setAction(null)} /> : <>
            <header className="agenda-panel-head"><div><span className="admin-kicker">CATALOGUE PÉDAGOGIQUE</span><h2>Liste des cours</h2></div>
                {showActions && <button className="primary" onClick={() => begin('create')}>+ Ajouter un cours</button>}</header>
            <form className="rooms-filters" onSubmit={e => { e.preventDefault(); apply(draft); }}>
                <label>Rechercher par nom<SearchInput value={draft} maxLength={255} onChange={e => setDraft(e.target.value)} /></label>
                <div className="rooms-buttons"><button>Rechercher</button><button type="button" onClick={() => { setDraft(''); apply(''); }}>Réinitialiser</button></div></form>
            {failed ? <div className="agenda-state"><p role="alert">Impossible de charger les cours.</p><button onClick={refresh}>Réessayer</button></div> :
                !list ? <p className="agenda-state" role="status">Chargement des cours…</p> : !list.cours.length ? <p className="agenda-state">Aucun cours trouvé.</p> : <>
                    <table className="agenda-table" aria-label="Cours"><thead><tr><th>Nom</th><th>Description</th>{showActions && <th>Actions</th>}</tr></thead>
                        <tbody>{list.cours.map(course => <tr key={course.id}><td data-label="Nom">{course.nom}</td>
                            <td data-label="Description">{course.description || '—'}</td>{showActions && <td data-label="Actions">{canManage(course) ? <div className="rooms-buttons">
                                <button aria-label={`Modifier ${course.nom}`} onClick={() => begin('edit', course)}>Modifier</button>
                                <button aria-label={`Supprimer ${course.nom}`} onClick={() => begin('delete', course)}>Supprimer</button>
                            </div> : 'Lecture seule'}</td>}</tr>)}</tbody></table>
                    {list.pagination.last_page > 1 && <nav className="agenda-pagination" aria-label="Pagination des cours">
                        <button disabled={page === 1} onClick={() => setPage(page - 1)}>Précédent</button><span>Page {page} sur {list.pagination.last_page}</span>
                        <button disabled={page >= list.pagination.last_page} onClick={() => setPage(page + 1)}>Suivant</button></nav>}
                </>}
        </>}
    </section>;
}
