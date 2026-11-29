import { useEffect, useState } from 'react';
import { request } from '../api';
import { SearchInput } from '../Icon';
import useDirectory from './useDirectory';
import './AdminRooms.css';

const labels = { admin: 'Administrateurs', responsable: 'Responsables de la planification' };
const actions = { edit: 'Modifier', disable: 'Désactiver', enable: 'Réactiver', delete: 'Supprimer' };

function AccountDirectory({ role, userId, onRename, onExpired }) {
    const endpoint = `/api/comptes/${role}`;
    const { list, failed, page, setPage, apply, refresh } = useDirectory(endpoint, onExpired);
    const [draft, setDraft] = useState('');
    const [action, setAction] = useState(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState(null);
    const [invalid, setInvalid] = useState({});
    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);

    const target = action?.account;
    const adding = action?.type === 'create';
    const addLabel = role === 'admin' ? 'Ajouter un administrateur' : 'Ajouter un responsable de la planification';
    function begin(type, account) { setInvalid({}); setNotice(null); setAction({ type, account }); }
    async function save(data) {
        if (busy) return;
        setBusy(true); setInvalid({}); setNotice(null);
        try {
            const result = await request(target ? `${endpoint}/${target.id}` : endpoint,
                action.type === 'delete' ? { method: 'DELETE' } : { method: adding ? 'POST' : 'PUT', body: JSON.stringify(data) });
            if (target?.id === userId && action.type === 'edit') onRename(result.compte.username);
            setAction(null); setNotice({ text: result.message }); refresh();
        } catch (err) {
            if (err.status === 401) { onExpired(); return; }
            if (err.status === 422) setInvalid(err.fields || {});
            if (err.status === 404) { setAction(null); refresh(); }
            setNotice({ error: true, text: err.status === 422 ? 'Veuillez vérifier les champs signalés.' :
                [403, 404, 409].includes(err.status) ? err.message : 'Action impossible. Veuillez réessayer.' });
        } finally { setBusy(false); }
    }
    function submit(event) {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(event.currentTarget));
        data.username = data.username.trim();
        if (adding && data.password !== data.password_confirmation) {
            setInvalid({ password_confirmation: true }); return;
        }
        save(data);
    }

    return <section className="agenda-panel rooms" aria-label={labels[role]}>
        {notice && <div className="rooms-toast" role={notice.error ? 'alert' : 'status'}>{notice.text}<button aria-label="Fermer le message" onClick={() => setNotice(null)}>×</button></div>}
        {adding || action?.type === 'edit' ? <form className="rooms-form" onSubmit={submit}><fieldset disabled={busy}>
            <legend>{adding ? addLabel : `Modifier le compte de ${target.username}`}</legend>
            <label>Nom<input name="nom" required maxLength={100} pattern=".*\S.*" autoComplete="family-name" defaultValue={target?.nom ?? ''} aria-invalid={!!invalid.nom} /></label>
            <label>Prénom<input name="prenom" required maxLength={100} pattern=".*\S.*" autoComplete="given-name" defaultValue={target?.prenom ?? ''} aria-invalid={!!invalid.prenom} /></label>
            <label>Nom d’utilisateur<input name="username" required maxLength={255} pattern=".*\S.*" autoFocus defaultValue={target?.username} aria-invalid={!!invalid.username} /></label>
            {invalid.username && <small>Choisissez un identifiant unique et non vide.</small>}
            {adding && <><label>Mot de passe temporaire<input name="password" type="password" required minLength={8} maxLength={255} autoComplete="new-password" aria-invalid={!!invalid.password} /></label>
                <label>Confirmer le mot de passe<input name="password_confirmation" type="password" required autoComplete="new-password" aria-invalid={!!invalid.password_confirmation} /></label>
                {(invalid.password || invalid.password_confirmation) && <small role="alert">Saisissez deux mots de passe identiques d’au moins 8 caractères.</small>}
                <p>Le mot de passe devra être changé à la première connexion.</p></>}
            <div className="rooms-buttons"><button className="primary">Enregistrer</button><button type="button" onClick={() => setAction(null)}>Annuler</button></div>
        </fieldset></form> : action ? <div className="rooms-confirm">
            <h2>{actions[action.type]} le compte de {target.username} ?</h2>
            <p>{action.type === 'delete' ? 'La suppression est définitive.' : action.type === 'disable' ? 'La connexion sera bloquée et les sessions révoquées. L’historique sera conservé.' : 'La personne pourra de nouveau se connecter.'}</p>
            <div className="rooms-buttons"><button disabled={busy} autoFocus onClick={() => setAction(null)}>Annuler</button><button disabled={busy} onClick={() => save({ login_enabled: action.type === 'enable' })}>Confirmer</button></div>
        </div> : <>
            <header className="agenda-panel-head"><h2>{labels[role]}</h2><button className="primary" onClick={() => begin('create')}>+ {addLabel}</button></header>
            <form className="rooms-filters" onSubmit={e => { e.preventDefault(); apply(draft); }}>
                <label>Rechercher par identifiant<SearchInput maxLength={255} value={draft} onChange={e => setDraft(e.target.value)} /></label>
                <div className="rooms-buttons"><button>Rechercher</button><button type="button" onClick={() => { setDraft(''); apply(''); }}>Réinitialiser</button></div></form>
            {failed ? <div className="agenda-state"><p role="alert">Impossible de charger les comptes.</p><button onClick={refresh}>Réessayer</button></div> :
                !list ? <p role="status" className="agenda-state">Chargement des comptes…</p> : !list.comptes.length ? <p className="agenda-state">Aucun compte trouvé.</p> :
                <table className="agenda-table"><thead><tr><th>Identifiant</th><th>Nom et prénom</th><th>Statut</th><th>Actions</th></tr></thead><tbody>{list.comptes.map(account =>
                    <tr key={account.id}><td data-label="Identifiant">{account.username}{account.id === userId && ' (vous)'}</td><td data-label="Nom et prénom">{[account.nom, account.prenom].filter(Boolean).join(' ') || 'À compléter'}</td><td data-label="Statut">{account.login_enabled ? 'Actif' : 'Inactif'}</td>
                        <td data-label="Actions"><div className="rooms-buttons">{(account.id === userId ? ['edit'] : ['edit', account.login_enabled ? 'disable' : 'enable', 'delete']).map(type =>
                            <button key={type} aria-label={`${actions[type]} ${account.username}`} onClick={() => begin(type, account)}>{actions[type]}</button>)}</div></td></tr>)}</tbody></table>}
            {list?.pagination.last_page > 1 && <nav className="agenda-pagination" aria-label="Pagination des comptes"><button disabled={page === 1} onClick={() => setPage(page - 1)}>Précédent</button>
                <span>Page {page} sur {list.pagination.last_page}</span><button disabled={page >= list.pagination.last_page} onClick={() => setPage(page + 1)}>Suivant</button></nav>}
        </>}
    </section>;
}

export default function AdminAccounts(props) {
    const [role, setRole] = useState('admin');
    return <><div className="agenda-views" role="group" aria-label="Catégories de comptes">{Object.entries(labels).map(([key, label]) =>
        <button key={key} aria-pressed={key === role} onClick={() => setRole(key)}>{label}</button>)}</div>
        <AccountDirectory key={role} role={role} {...props} /></>;
}
