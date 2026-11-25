import { fireEvent, render, screen, within } from '@testing-library/react';
import AdminTimetable from './AdminTimetable';
import { layoutDay } from './WeekTimetable';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const booking = (id, start, end) => ({ id, start: `2027-01-03T${start}:00`, end: `2027-01-03T${end}:00`,
    cours: { nom: `Cours ${id}` }, salle: { nom: `Salle ${id}` }, enseignant: { prenom: 'Sara', nom: 'Benali' } });

test('overlap chains share lanes, adjacent bookings can reuse them, and times retain minute precision', () => {
    const blocks = layoutDay([booking(4, '12:00', '13:00'), booking(1, '09:10', '10:15'), booking(2, '09:12', '11:30'), booking(3, '10:15', '12:00')]);
    expect(blocks.map(({ lane, lanes }) => [lane, lanes])).toEqual([[0, 2], [1, 2], [0, 2], [0, 1]]);
    expect(blocks[0]).toMatchObject({ start: 550, end: 615 });
});

test('Sunday belongs to the preceding Monday; extended hours, booking details and week navigation work across New Year', async () => {
    request.mockResolvedValueOnce({ reservations: [booking(1, '07:07', '08:00'), booking(2, '18:05', '19:23')] })
        .mockResolvedValue({ reservations: [] });
    render(<AdminTimetable today="2027-01-03" onExpired={jest.fn()} />);
    expect(screen.getByRole('button', { name: 'Vue par semaine' })).toHaveAttribute('aria-pressed', 'true');
    const block = await screen.findByRole('button', { name: /Cours 1, Salle 1/ });
    expect(request).toHaveBeenLastCalledWith('/api/timetable?start_date=2026-12-28&end_date=2027-01-03', expect.anything());
    expect(screen.getByText('07:00')).toBeInTheDocument();
    expect(screen.getByText('19:30')).toBeInTheDocument();
    // jsdom has no native dialog implementation.
    const dialog = document.querySelector('dialog');
    dialog.showModal = () => dialog.setAttribute('open', '');
    dialog.close = () => { dialog.removeAttribute('open'); fireEvent(dialog, new Event('close')); };
    fireEvent.click(block);
    expect(within(screen.getByRole('dialog')).getByText('Enseignant : Sara Benali')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Fermer' }));
    expect(block).toHaveFocus();
    for (const [button, monday, sunday] of [['Semaine suivante', '2027-01-04', '2027-01-10'], ['Semaine précédente', '2026-12-28', '2027-01-03'],
        ['Semaine précédente', '2026-12-21', '2026-12-27'], ['Cette semaine', '2026-12-28', '2027-01-03']]) {
        fireEvent.click(screen.getByRole('button', { name: button }));
        await screen.findByText('Aucune réservation confirmée cette semaine.');
        expect(request).toHaveBeenLastCalledWith(`/api/timetable?start_date=${monday}&end_date=${sunday}`, expect.anything());
        expect(screen.getByText('08:00')).toBeInTheDocument(); expect(screen.getByText('18:15')).toBeInTheDocument();
    }
});
