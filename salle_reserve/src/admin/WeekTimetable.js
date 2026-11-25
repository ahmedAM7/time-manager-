import { Fragment, useRef, useState } from 'react';
import { addDay, mondayOf, useTimetableRange } from './timetableRange';
import './WeekTimetable.css';

const dateLabel = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const dayLabel = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', day: 'numeric', month: 'numeric', timeZone: 'UTC' });
const formatDate = (date, formatter) => formatter.format(new Date(`${date}T12:00:00Z`));
const time = stamp => stamp.slice(11, 16);
const minute = stamp => Number(stamp.slice(11, 13)) * 60 + Number(stamp.slice(14, 16));
const hhmm = m => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
const teacher = e => `${e.enseignant.prenom} ${e.enseignant.nom}`;
const slotMinutes = 15;

// Reuse the first free lane so overlapping bookings stack within their day.
export function layoutDay(events) {
    let group = [], laneEnds = [], groupEnd = -1;
    const placed = [];
    function flush() {
        group.forEach(item => placed.push({ ...item, lanes: laneEnds.length }));
        group = []; laneEnds = [];
    }
    for (const event of [...events].sort((a, b) => a.start.localeCompare(b.start) || a.id - b.id)) {
        const start = minute(event.start), end = minute(event.end);
        if (start >= groupEnd) { flush(); groupEnd = end; }
        groupEnd = Math.max(groupEnd, end);
        const free = laneEnds.findIndex(until => until <= start);
        const lane = free < 0 ? laneEnds.length : free;
        laneEnds[lane] = end;
        group.push({ event, start, end, lane });
    }
    flush();
    return placed;
}

function WeekGrid({ events, monday }) {
    const [selected, setSelected] = useState(null);
    const trigger = useRef(null);
    const details = useRef(null);
    const days = Array.from({ length: 7 }, (_, i) => addDay(monday, i));
    let first = 8 * 60, last = 18 * 60 + 15;
    const byDay = new Map(days.map(d => [d, []]));
    events.forEach(e => {
        byDay.get(e.start.slice(0, 10))?.push(e);
        first = Math.min(first, Math.floor(minute(e.start) / slotMinutes) * slotMinutes);
        last = Math.max(last, Math.ceil(minute(e.end) / slotMinutes) * slotMinutes);
    });
    const span = last - first;
    const ticks = Array.from({ length: span / slotMinutes + 1 }, (_, i) => first + i * slotMinutes);
    function close() { setSelected(null); trigger.current?.focus(); }
    return <>
        {!events.length && <p className="agenda-state">Aucune réservation confirmée cette semaine.</p>}
        <div className="week-scroll" tabIndex="0" role="region" aria-label="Planning hebdomadaire, du lundi au dimanche">
            <div className="week-grid" style={{ '--slots': span / slotMinutes }}>
                <div className="week-day">Jour</div>
                <div className="week-axis">{ticks.filter(m => m === first || m === last || (m % 60 === 0 && m - first >= 30 && last - m >= 30)).map(m =>
                    <span key={m} style={{ left: `${100 * (m - first) / span}%` }}>{hhmm(m)}</span>)}</div>
                {days.map(d => {
                    const blocks = layoutDay(byDay.get(d));
                    const laneCount = blocks.reduce((max, block) => Math.max(max, block.lanes), 1);
                    return <Fragment key={d}>
                    <div className="week-day"><time dateTime={d}>{formatDate(d, dayLabel)}</time></div>
                    <div className="week-row" style={{ '--lanes': laneCount }}>
                    {ticks.filter(m => m % 60 === 0).map(m => <i aria-hidden="true" key={m} style={{ left: `${100 * (m - first) / span}%` }} />)}
                    {blocks.map(({ event: e, start, end, lane }) => <button key={e.id} type="button" className="week-event"
                        aria-label={`${e.cours.nom}, ${e.salle.nom}, ${teacher(e)}, ${time(e.start)} – ${time(e.end)}`} aria-haspopup="dialog"
                        style={{ left: `${100 * (start - first) / span}%`, width: `${100 * (end - start) / span}%`, top: `${100 * lane / laneCount}%`, height: `${100 / laneCount}%` }}
                        onClick={ev => { trigger.current = ev.currentTarget; setSelected(e); details.current.showModal(); }}>
                        <strong>{e.cours.nom}</strong><span>{time(e.start)} – {time(e.end)}</span><span>{e.salle.nom}</span><span>{teacher(e)}</span>
                    </button>)}
                    </div></Fragment>;
                })}
            </div>
        </div>
        <dialog className="week-detail" ref={details} aria-labelledby="week-detail-title" onClose={close}>
            {selected && <><h3 id="week-detail-title">{selected.cours.nom}</h3><p>{formatDate(selected.start.slice(0, 10), dateLabel)} · {time(selected.start)} – {time(selected.end)}</p>
                <p>Salle : {selected.salle.nom}</p><p>Enseignant : {teacher(selected)}</p>
                <button onClick={() => details.current.close()}>Fermer</button></>}
        </dialog>
    </>;
}

function WeekSchedule({ monday, sunday, onExpired }) {
    const { events, failed, retry } = useTimetableRange(monday, sunday, onExpired);
    if (failed) return <div className="agenda-state"><p role="alert">Impossible de charger la semaine.</p><button onClick={retry}>Réessayer</button></div>;
    if (!events) return <p className="agenda-state" role="status">Chargement de la semaine…</p>;
    return <WeekGrid monday={monday} events={events} />;
}

export default function WeekTimetable({ today, onExpired }) {
    const [selected, setSelected] = useState(null);
    const monday = selected || mondayOf(today), sunday = addDay(monday, 6);
    return <><div className="tt-controls"><button onClick={() => setSelected(addDay(monday, -7))}>Semaine précédente</button>
        <button onClick={() => setSelected(null)}>Cette semaine</button><button onClick={() => setSelected(addDay(monday, 7))}>Semaine suivante</button>
        <strong>{formatDate(monday, dateLabel)} – {formatDate(sunday, dateLabel)}</strong></div>
        <WeekSchedule key={monday} monday={monday} sunday={sunday} onExpired={onExpired} /></>;
}
