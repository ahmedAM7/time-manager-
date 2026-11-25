import { useState } from 'react';
import { addDay, useTimetableRange } from './timetableRange';
import WeekTimetable from './WeekTimetable';
import useReservationPage, { ReservationPages } from './useReservationPage';
import './AdminTimetable.css';

const teacherName = t => `${t.prenom} ${t.nom}`;
// The API supplies local wall times. Never convert them to the browser's timezone.
const clockTime = stamp => stamp.slice(11, 16);
const minutes = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const unique = (events, key) => [...new Map(events.map(e => [e[key].id, e[key]])).values()]
    .sort((a, b) => a.nom.localeCompare(b.nom, 'fr'));

function EventDetails({ event }) {
    return <div className="tt-booking"><strong>{event.cours.nom}</strong>
        <span>{clockTime(event.start)} – {clockTime(event.end)}</span><span>{teacherName(event.enseignant)}</span></div>;
}

function RoomGrid({ events }) {
    const rooms = unique(events, 'salle');
    const times = [...new Set(events.flatMap(e => [clockTime(e.start), clockTime(e.end)]))].sort();
    const byRoom = new Map(rooms.map(r => [r.id, new Map()]));
    events.forEach(e => byRoom.get(e.salle.id).set(clockTime(e.start), e));
    // Each row starts at a booking boundary; a booking spans all intervals it occupies.
    const occupiedUntil = new Map();
    return <div className="tt-scroll" tabIndex="0" role="region" aria-label="Grille des salles">
        <table className="tt-grid"><thead><tr><th scope="col">Heure</th>{rooms.map(r => <th scope="col" key={r.id}>{r.nom}</th>)}</tr></thead>
            <tbody>{times.slice(0, -1).map((time, i) => <tr key={time} style={{ height: Math.min(120, Math.max(38, minutes(times[i + 1]) - minutes(time))) }}>
                <th scope="row">{time}</th>{rooms.map(room => {
                    if (occupiedUntil.get(room.id) > time) return null;
                    const event = byRoom.get(room.id).get(time);
                    if (!event) return <td key={room.id} />;
                    const end = clockTime(event.end);
                    occupiedUntil.set(room.id, end);
                    return <td key={room.id} rowSpan={times.indexOf(end) - i}><EventDetails event={event} /></td>;
                })}</tr>)}</tbody></table></div>;
}

function DaySchedule({ date, onExpired }) {
    const { events, failed, retry } = useTimetableRange(date, date, onExpired);
    const [room, setRoom] = useState('');
    const [teacher, setTeacher] = useState('');
    if (failed) return <div className="agenda-state"><p role="alert">Impossible de charger l’emploi du temps.</p><button onClick={retry}>Réessayer</button></div>;
    if (!events) return <p className="agenda-state" role="status">Chargement de l’emploi du temps…</p>;
    if (!events.length) return <p className="agenda-state">Aucune réservation confirmée pour cette journée.</p>;
    const visible = events.filter(e => (!room || String(e.salle.id) === room) && (!teacher || String(e.enseignant.id) === teacher));
    return <><div className="tt-controls"><label>Salle<select value={room} onChange={e => setRoom(e.target.value)}>
        <option value="">Toutes les salles</option>{unique(events, 'salle').map(r => <option key={r.id} value={r.id}>{r.nom}</option>)}</select></label>
        <label>Enseignant<select value={teacher} onChange={e => setTeacher(e.target.value)}><option value="">Tous les enseignants</option>
            {unique(events, 'enseignant').map(t => <option key={t.id} value={t.id}>{teacherName(t)}</option>)}</select></label>
        {(room || teacher) && <button onClick={() => { setRoom(''); setTeacher(''); }}>Réinitialiser</button>}</div>
        {!visible.length ? <p className="agenda-state">Aucune réservation pour ces filtres.</p> : <>
            <RoomGrid events={visible} />
            <ul className="tt-mobile" aria-label="Réservations par horaire">{visible.map(e => <li key={e.id}><b>{e.salle.nom}</b><EventDetails event={e} /></li>)}</ul>
        </>}</>;
}

const dateHeading = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });

function AllDates({ onExpired }) {
    const { result, failed, retry, page, setPage } = useReservationPage({ status: 'confirmee', onExpired });
    if (failed) return <div className="agenda-state"><p role="alert">Impossible de charger l’emploi du temps.</p><button onClick={retry}>Réessayer</button></div>;
    if (!result) return <p className="agenda-state" role="status">Chargement de l’emploi du temps…</p>;
    if (!result.reservations.length) return <p className="agenda-state">Aucune réservation confirmée.</p>;
    // The API orders the complete list by date, start time and id before paginating.
    const days = new Map();
    result.reservations.forEach(r => {
        if (!days.has(r.date)) days.set(r.date, []);
        days.get(r.date).push(r);
    });
    return <>{Array.from(days, ([date, rows]) => <section key={date} className="tt-day-group">
        <h3><time dateTime={date}>{dateHeading.format(new Date(`${date}T00:00:00Z`))}</time></h3>
        <ul>{rows.map(r => <li key={r.id} className="tt-booking"><strong>{r.cours.nom}</strong>
            <span>{r.heure_debut.slice(0, 5)} – {r.heure_fin.slice(0, 5)}</span>
            <span>Salle : {r.salle.nom}</span><span>Enseignant : {teacherName(r.enseignant)}</span></li>)}</ul>
    </section>)}<ReservationPages page={page} last={result.pagination.last_page} setPage={setPage} /></>;
}

export default function AdminTimetable({ today, onExpired }) {
    const [view, setView] = useState('week');
    const [selected, setSelected] = useState(null);
    const date = selected || today;
    return <section className="agenda-panel timetable" aria-labelledby="tt-title">
        <header className="agenda-panel-head"><div><span className="admin-kicker">HEURE DE CASABLANCA</span><h2 id="tt-title">Planning des salles</h2></div></header>
        <div className="agenda-views" role="group" aria-label="Affichage du planning">
            <button aria-pressed={view === 'week'} onClick={() => setView('week')}>Vue par semaine</button>
            <button aria-pressed={view === 'all'} onClick={() => setView('all')}>Toutes les dates</button>
            <button aria-pressed={view === 'day'} onClick={() => setView('day')}>Vue par jour</button>
        </div>
        {view === 'week' ? <WeekTimetable today={today} onExpired={onExpired} /> : view === 'day' ? <><div className="tt-controls"><label>Journée affichée<input type="date" value={date} onChange={e => { if (e.target.value) setSelected(e.target.value); }} /></label>
            <button onClick={() => setSelected(addDay(date, -1))}>Jour précédent</button><button onClick={() => setSelected(null)}>Aujourd’hui</button>
            <button onClick={() => setSelected(addDay(date, 1))}>Jour suivant</button></div>
        <DaySchedule key={date} date={date} onExpired={onExpired} /></> : <AllDates onExpired={onExpired} />}
    </section>;
}
