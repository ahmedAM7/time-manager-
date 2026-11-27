import { useEffect, useState } from 'react';
import useReservationPage, { ReservationPages } from '../admin/useReservationPage';
import '../admin/AdminDashboard.css';
import AdminTimetable from '../admin/AdminTimetable';
import AdminRooms from '../admin/AdminRooms';
import AdminCourses from '../admin/AdminCourses';
import AdminSchedule from '../admin/AdminSchedule';
import TeacherCreate from './TeacherCreate';
import Icon from '../Icon';

const dateFormat = new Intl.DateTimeFormat('fr-CA', { timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit' });
const labelFormat = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Africa/Casablanca', dateStyle: 'full' });

export default function TeacherDashboard({ username, onLogout, onExpired, busy, error }) {
    const [now, setNow] = useState(() => new Date());
    const [menu, setMenu] = useState(false);
    const [section, setSection] = useState('Mes cours du jour');
    const [creating, setCreating] = useState(false);
    const [notice, setNotice] = useState('');
    const [reload, setReload] = useState(0);
    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(''), 6000);
        return () => clearTimeout(timer);
    }, [notice]);
    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 30000);
        return () => clearInterval(timer);
    }, []);
    const { year, month, day } = Object.fromEntries(dateFormat.formatToParts(now).map(part => [part.type, part.value]));
    const today = `${year}-${month}-${day}`;
    const { result, failed, retry, page, setPage } = useReservationPage({ day: today, status: 'confirmee', onExpired, endpoint: '/api/mes-reservations' });
    return <div className="admin-shell">
        <aside className="admin-sidebar"><div className="admin-brand"><strong>Espace enseignant</strong></div>
            <button className="admin-menu" aria-controls="teacher-navigation" aria-expanded={menu} onClick={() => setMenu(!menu)}>Menu</button>
            <div id="teacher-navigation" className={`admin-navigation ${menu ? 'is-open' : ''}`}><nav aria-label="Navigation enseignant">
                {['Mes cours du jour', 'Mes réservations', 'Emploi du temps', 'Salles', 'Cours'].map(name => <button key={name} aria-current={section === name ? 'page' : undefined}
                    onClick={() => { setSection(name); setMenu(false); setCreating(false); setNotice(''); }}>
                    {name === 'Mes cours du jour' && <span><Icon name="home" /></span>}
                    {name === 'Salles' && <span><Icon name="school" /></span>}{name}</button>)}</nav>
                <div className="admin-account"><span>Connecté en tant que <strong>{username}</strong></span>
                    <button disabled={busy} onClick={onLogout}>{busy ? 'Déconnexion…' : 'Se déconnecter'}</button></div></div>
        </aside>
        <main className="admin-main"><header className="admin-heading"><div><span className="admin-kicker">ESPACE ENSEIGNANT</span>
            <h1>{section}</h1><time dateTime={today}>{labelFormat.format(now)}</time></div>
            {!creating && section === 'Mes réservations' && <div className="admin-action"><button onClick={() => { setCreating(true); setNotice(''); }}>+ Nouvelle réservation</button></div>}</header>
            {error && <p role="alert" className="error-message">{error}</p>}
            {notice && <div className="rooms-toast" role="status">{notice}<button aria-label="Fermer le message" onClick={() => setNotice('')}>×</button></div>}
            {creating ? <TeacherCreate today={today} onExpired={onExpired} onCancel={() => setCreating(false)} onSaved={message => { setCreating(false); setSection('Mes réservations'); setNotice(message); setReload(n => n + 1); retry(); }} /> :
            section === 'Mes réservations' ? <AdminSchedule key={reload} own today={today} onExpired={onExpired} onSaved={message => { setNotice(message); retry(); }} /> :
            section === 'Emploi du temps' ? <AdminTimetable today={today} onExpired={onExpired} /> :
            section === 'Salles' ? <AdminRooms readOnly onExpired={onExpired} /> :
            section === 'Cours' ? <AdminCourses readOnly ownCourses onExpired={onExpired} /> :
            <section className="agenda-panel" aria-labelledby="teacher-courses-title"><header className="agenda-panel-head">
                <div><span className="admin-kicker">HEURE DE CASABLANCA</span><h2 id="teacher-courses-title">Mes réservations confirmées</h2></div>
                {result && <span className="agenda-count">{result.pagination.total} confirmée{result.pagination.total > 1 ? 's' : ''}</span>}
            </header>
            {failed ? <div className="agenda-state"><p role="alert">Impossible de charger vos cours.</p><button onClick={retry}>Réessayer</button></div> :
                !result ? <p className="agenda-state" role="status">Chargement de vos cours…</p> :
                !result.reservations.length ? <p className="agenda-state">Aucun cours confirmé pour aujourd’hui.</p> :
                <table className="agenda-table" aria-labelledby="teacher-courses-title"><thead><tr><th>Horaire</th><th>Salle</th><th>Cours</th></tr></thead>
                    <tbody>{result.reservations.map(r => <tr key={r.id}><td data-label="Horaire" className="agenda-time">{r.heure_debut.slice(0, 5)} – {r.heure_fin.slice(0, 5)}</td>
                        <td data-label="Salle">{r.salle.nom}</td><td data-label="Cours">{r.cours.nom}</td></tr>)}</tbody></table>}
            <ReservationPages page={page} last={result?.pagination.last_page} setPage={setPage} />
            </section>}
        </main>
    </div>;
}
