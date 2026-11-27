import { useEffect, useState } from 'react';
import { request } from '../api';
import { SearchInput } from '../Icon';
import useDirectory from './useDirectory';
import './AdminRooms.css';

const endpoint = '/api/enseignants';
const fullName = teacher => `${teacher.prenom} ${teacher.nom}`;
const profileFields = { nom: 'Nom', prenom: 'Prénom', email: 'Adresse e-mail' };
const labels = { deactivate: 'Désactiver', reactivate: 'Réactiver', delete: 'Supprimer' };

function ProfileForm({ teacher, accountOnly, invalid, busy, onSave, onCancel }) {
    function submit(event) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const keys = accountOnly ? [] : Object.keys(profileFields);
        const profile = Object.fromEntries(keys.map(key => [key, data.get(key).trim()]));
        if (!teacher || accountOnly) Object.assign(profile, { username: data.get('username').trim(), password: data.get('password'), password_confirmation: data.get('password_confirmation') });
        onSave(profile);
    }
    return <form className="rooms-form" onSubmit={submit}><fieldset disabled={busy}>
        <legend>{accountOnly ? `Créer un compte pour ${fullName(teacher)}` : teacher ? `Modifier le profil de ${fullName(teacher)}` : 'Ajouter un enseignant'}</legend>
        {!teacher && <p>Le profil et son compte de connexion seront créés ensemble.</p>}
        {!accountOnly && Object.entries(profileFields).map(([key, text]) => <label key={key}>{text}
            <input name={key} defaultValue={teacher?.[key] || ''} type={key === 'email' ? 'email' : 'text'} required
                pattern={key === 'email' ? undefined : '.*\\S.*'} maxLength={key === 'email' ? 255 : 100}
                aria-invalid={invalid.includes(key) || undefined} autoFocus={key === 'nom'} />
        </label>)}
        {(!teacher || accountOnly) && <>
            <label>Nom d’utilisateur<input name="username" required maxLength={255} autoComplete="off" aria-invalid={invalid.includes('username') || undefined} /></label>
            <label>Mot de passe temporaire<input name="password" type="password" required minLength={8} maxLength={255} autoComplete="new-password" aria-invalid={invalid.includes('password') || undefined} /></label>
            <label>Confirmer le mot de passe<input name="password_confirmation" type="password" required minLength={8} maxLength={255} autoComplete="new-password" /></label>
            <p>L’enseignant devra choisir un nouveau mot de passe à sa première connexion.</p>
        </>}
        {invalid.length > 0 && <p>Vérifiez les champs signalés.{invalid.includes('email') && ' L’adresse e-mail doit être valide et unique.'}{invalid.includes('username') && ' Le nom d’utilisateur doit être unique.'}{invalid.includes('password') && ' Le mot de passe doit contenir au moins 8 caractères et correspondre à la confirmation.'}</p>}
        <div className="rooms-buttons"><button className="primary">{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
            <button type="button" onClick={onCancel}>Annuler</button></div>
    </fieldset></form>;
}

export default function AdminTeachers({ onExpired, readOnly = false }) {
    const [draft, setDraft] = useState('');
    const { list, failed, page, setPage, apply, refresh } = useDirectory(endpoint, onExpired);
    const [action, setAction] = useState(null);
    const [busy, setBusy] = useState(false);
    const [invalid, setInvalid] = useState([]);
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);

    function begin(type, teacher) {
        setInvalid([]); setNotice(null); setAction({ type, teacher });
    }

    async function save(profile) {
        if (busy) return;
        const { type, teacher } = action;
        const options = type === 'delete' ? { method: 'DELETE' } : {
            method: teacher && type !== 'account' ? 'PUT' : 'POST', body: JSON.stringify(profile ?? { actif: type === 'reactivate' }),
        };
        setBusy(true); setInvalid([]);
        try {
            const result = await request(teacher ? `${endpoint}/${teacher.id}${type === 'account' ? '/account' : ''}` : endpoint, options);
            const text = type === 'deactivate' ? 'Profil enseignant désactivé.' : type === 'reactivate' ? 'Profil enseignant réactivé.' : result.message;
            setAction(null); setNotice({ text }); refresh();
        } catch (err) {
            if (err.status === 401) { onExpired(); return; }
            if (err.status === 422) setInvalid(Object.keys(err.fields || {}));
            if (err.status === 409 && type === 'delete') setAction({ type: 'blocked', teacher });
            if (err.status === 404) { setAction(null); refresh(); }
            const text = err.status === 422 ? 'Les informations du profil ne sont pas valides.' :
                err.status === 404 ? 'Ce profil est introuvable.' : [403, 409].includes(err.status) ? err.message : 'Action impossible. Veuillez réessayer.';
            setNotice({ text, error: true });
        } finally { setBusy(false); }
    }

    const teacher = action?.teacher;
    return <section className="agenda-panel rooms" aria-label="Gestion des enseignants">
        {notice && <div className="rooms-toast" role={notice.error ? 'alert' : 'status'}>{notice.text}
            <button aria-label="Fermer le message" onClick={() => setNotice(null)}>×</button></div>}
        {['create', 'edit', 'account'].includes(action?.type) ? <ProfileForm teacher={teacher} accountOnly={action.type === 'account'} busy={busy} invalid={invalid} onSave={save} onCancel={() => setAction(null)} /> :
            action?.type === 'blocked' ? <div className="rooms-confirm"><h2>Profil conservé</h2>
                <p>L’historique des réservations de {fullName(teacher)} doit être conservé.</p>
                <div className="rooms-buttons"><button onClick={() => setAction(null)}>Retour à la liste</button>
                    {teacher.actif && <button onClick={() => begin('deactivate', teacher)}>Désactiver ce profil</button>}</div></div> :
            action ? <div className="rooms-confirm"><h2>{labels[action.type]} le profil de {fullName(teacher)} ?</h2>
                <p>{action.type === 'delete' ? 'La suppression est définitive. Si un compte est lié, sa connexion sera désactivée.' :
                    action.type === 'deactivate' ? 'Le profil et son historique seront conservés. Si un compte est lié, sa connexion sera désactivée et ses sessions perdront leur accès.' :
                    'Le profil redeviendra actif. Si un compte est lié, l’enseignant pourra se reconnecter.'}</p>
                <div className="rooms-buttons"><button autoFocus disabled={busy} onClick={() => setAction(null)}>Annuler</button>
                    <button disabled={busy} onClick={() => save()}>Confirmer</button></div></div> : <>
                <header className="agenda-panel-head"><div><span className="admin-kicker">CORPS ENSEIGNANT</span><h2>Liste des enseignants</h2></div>
                    {!readOnly && <button className="primary" onClick={() => begin('create')}>+ Ajouter un enseignant</button>}</header>
                <form className="rooms-filters" onSubmit={e => { e.preventDefault(); apply(draft); }}>
                    <label>Nom, prénom ou e-mail<SearchInput maxLength={255} value={draft} onChange={e => setDraft(e.target.value)} /></label>
                    <div className="rooms-buttons"><button>Rechercher</button><button type="button" onClick={() => { setDraft(''); apply(''); }}>Réinitialiser</button></div></form>
                {failed ? <div className="agenda-state"><p role="alert">Impossible de charger les enseignants.</p><button onClick={refresh}>Réessayer</button></div> :
                    !list ? <p className="agenda-state" role="status">Chargement des enseignants…</p> :
                    !list.enseignants.length ? <p className="agenda-state">Aucun enseignant trouvé.</p> : <>
                        <table className="agenda-table" aria-label="Enseignants"><thead><tr>{['Enseignant', 'E-mail', 'Statut', ...(!readOnly ? ['Actions'] : [])].map(label => <th key={label}>{label}</th>)}</tr></thead>
                            <tbody>{list.enseignants.map(t => <tr key={t.id}><td data-label="Enseignant">{fullName(t)}</td><td data-label="E-mail">{t.email}</td>
                                <td data-label="Statut">{t.actif ? 'Actif' : 'Inactif'}</td>{!readOnly && <td data-label="Actions"><div className="rooms-buttons">
                                    {['edit', t.actif ? 'deactivate' : 'reactivate', 'delete'].map(type => {
                                        const label = labels[type] || 'Modifier';
                                        return <button key={type} aria-label={`${label} ${fullName(t)}`} onClick={() => begin(type, t)}>{label}</button>;
                                    })}
                                    {!t.user_id && t.actif && <button onClick={() => begin('account', t)}>Créer un compte de connexion</button>}</div></td>}</tr>)}</tbody></table>
                        {list.pagination.last_page > 1 && <nav className="agenda-pagination" aria-label="Pagination des enseignants">
                            <button disabled={page === 1} onClick={() => setPage(page - 1)}>Précédent</button><span>Page {page} sur {list.pagination.last_page}</span>
                            <button disabled={page >= list.pagination.last_page} onClick={() => setPage(page + 1)}>Suivant</button></nav>}
                    </>}
            </>}
    </section>;
}
