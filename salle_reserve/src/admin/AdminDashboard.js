import { useEffect, useState } from 'react';
import AdminSchedule from './AdminSchedule';
import AdminRooms from './AdminRooms';
import AdminTeachers from './AdminTeachers';
import AdminAccounts from './AdminAccounts';
import AdminCourses from './AdminCourses';
import ReservationForm from './ReservationForm';
import AdminTimetable from './AdminTimetable';
import './AdminDashboard.css';
import Icon from '../Icon';

const timezone = 'Africa/Casablanca';
const dayFormat = new Intl.DateTimeFormat('fr-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' });
const titleFormat = new Intl.DateTimeFormat('fr-FR', { timeZone: timezone, dateStyle: 'full' });
const sections = (reservationSection, isAdmin) => [
    ['Tableau de bord', <Icon name="home" />], ['Salles', <Icon name="school" />], ['Enseignants', '♙'],
    ...(isAdmin ? [['Comptes', '☷']] : []), ['Cours', '▥'], [reservationSection, '▣'], ['Emploi du temps', '◷'],
];

export default function AdminDashboard({ role = 'admin', username, userId, onRename, busy, error, onLogout, onExpired }) {
    const [section, setSection] = useState('Tableau de bord');
    const [menu, setMenu] = useState(false);
    const [creating, setCreating] = useState(false);
    const [notice, setNotice] = useState(null);
    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), 6000);
        return () => clearTimeout(timer);
    }, [notice]);
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);
        return () => window.clearInterval(timer);
    }, []);
    const { year, month, day } = Object.fromEntries(dayFormat.formatToParts(now).map(part => [part.type, part.value]));
    const today = `${year}-${month}-${day}`;
    const home = section === 'Tableau de bord';
    const canManageDirectories = role === 'admin';
    const canManageReservations = role === 'responsable';
    const reservationSection = canManageReservations ? 'Réservations' : 'Historique des réservations';
    const roleName = canManageDirectories ? 'administrateur' : 'responsable de planning';
    function openSection(name) { setSection(name); setMenu(false); setCreating(false); setNotice(null); }

    return <div className="admin-shell">
        <aside className="admin-sidebar">
            <div className="admin-brand"><strong>Espace {roleName}</strong></div>
            <button className="admin-menu" aria-controls="admin-navigation" aria-expanded={menu} onClick={() => setMenu(!menu)}>Menu</button>
            <div id="admin-navigation" className={`admin-navigation ${menu ? 'is-open' : ''}`}>
                <nav aria-label={`Navigation ${roleName}`}>{sections(reservationSection, canManageDirectories).map(([name, icon]) => {
                    return <button key={name}
                        aria-current={section === name ? 'page' : undefined} onClick={() => openSection(name)}>
                        <span aria-hidden="true">{icon}</span>{name}</button>;
                })}</nav>
                <div className="admin-account"><span>Connecté en tant que <strong>{username}</strong></span>
                    <button onClick={onLogout} disabled={busy}>{busy ? 'Déconnexion…' : 'Se déconnecter'}</button></div>
            </div>
        </aside>
        <main className="admin-main">
            <header className="admin-heading"><div><span className="admin-kicker">{canManageDirectories ? 'ADMINISTRATION' : 'PLANNING'}</span>
                <h1>{section}</h1><time dateTime={today}>{titleFormat.format(now)}</time></div>
                {canManageReservations && !creating && (home || section === 'Réservations') && <div className="admin-action"><button onClick={() => { setCreating(true); setMenu(false); setNotice(null); }}>+ Nouvelle réservation</button></div>}
            </header>
            {error && <p role="alert" className="error-message">{error}</p>}
            {notice && <div className="rooms-toast" role="status">{notice.text}<button aria-label="Fermer le message" onClick={() => setNotice(null)}>×</button></div>}
            {canManageReservations && creating ? <ReservationForm today={today} onExpired={onExpired} onCancel={() => setCreating(false)}
                onSaved={text => { setNotice({ text }); setCreating(false); }} /> :
                section === 'Salles' ? <AdminRooms onExpired={onExpired} readOnly={!canManageDirectories} /> :
                section === 'Enseignants' ? <AdminTeachers onExpired={onExpired} readOnly={!canManageDirectories} /> :
                section === 'Comptes' && canManageDirectories ? <AdminAccounts userId={userId} onRename={onRename} onExpired={onExpired} /> :
                section === 'Cours' ? <AdminCourses onExpired={onExpired} readOnly={!canManageDirectories} /> :
                section === 'Emploi du temps' ? <AdminTimetable today={today} onExpired={onExpired} /> :
                <AdminSchedule key={home ? today : 'history'} day={home ? today : null} today={today} onExpired={onExpired}
                    readOnly={!canManageReservations} onSaved={text => setNotice({ text })}
                    onHistory={canManageReservations ? () => openSection('Réservations') : undefined} />}
        </main>
    </div>;
}
