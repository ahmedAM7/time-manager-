import { fireEvent, render, screen, within } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import AdminTimetable from './AdminTimetable';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
beforeEach(() => request.mockReset());

const event = { id: 1, start: '2026-11-24T09:00:00', end: '2026-11-24T10:30:00', salle: { id: 3, nom: 'A-102' },
    enseignant: { id: 4, prenom: 'Sara', nom: 'Benali' }, cours: { nom: 'Analyse' } };
const concurrent = { ...event, id: 2, start: '2026-11-24T09:30:00', salle: { id: 5, nom: 'B-204' },
    enseignant: { id: 6, prenom: 'Ali', nom: 'Amrani' }, cours: { nom: 'Physique' } };

test('admin opens today in Casablanca, sees parallel bookings in room columns and combines filters', async () => {
    jest.useFakeTimers().setSystemTime(new Date('2026-11-23T23:30:00Z'));
    try {
        request.mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } })
            .mockResolvedValueOnce({ reservations: [], pagination: { last_page: 1 } }).mockResolvedValueOnce({ reservations: [event, concurrent] });
        render(<AdminDashboard username="admin" onExpired={jest.fn()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Emploi du temps' }));
        fireEvent.click(screen.getByRole('button', { name: 'Vue par jour' }));
        const table = within(await screen.findByRole('table'));
        expect(screen.getByLabelText('Journée affichée')).toHaveValue('2026-11-24');
        expect(request).toHaveBeenCalledWith('/api/timetable?start_date=2026-11-24&end_date=2026-11-24', expect.anything());
        expect(table.getByRole('columnheader', { name: 'B-204' })).toBeInTheDocument();
        expect(table.getByText('Analyse').closest('td')).toHaveAttribute('rowspan', '2');
        expect(table.getByText('09:00 – 10:30')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Salle'), { target: { value: '3' } });
        expect(table.queryByText('Physique')).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Enseignant'), { target: { value: '6' } });
        expect(screen.getByText('Aucune réservation pour ces filtres.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Réinitialiser' }));
        expect(within(screen.getByRole('table')).getByText('Physique')).toBeInTheDocument();
    } finally { jest.useRealTimers(); }
});

test('navigates across a year boundary, selects a date and returns to today', async () => {
    request.mockResolvedValue({ reservations: [] });
    render(<AdminTimetable today="2026-12-31" onExpired={jest.fn()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Vue par jour' }));
    for (const [name, expected] of [['Jour suivant', '2027-01-01'], ['Jour précédent', '2026-12-31'], ['Journée affichée', '2027-05-10'], ['Aujourd’hui', '2026-12-31']]) {
        if (name === 'Journée affichée') fireEvent.change(screen.getByLabelText(name), { target: { value: expected } });
        else fireEvent.click(screen.getByRole('button', { name }));
        await screen.findByText('Aucune réservation confirmée pour cette journée.');
        expect(request).toHaveBeenLastCalledWith(`/api/timetable?start_date=${expected}&end_date=${expected}`, expect.anything());
    }
});

test('distinguishes a failed timetable request from an empty day and retries', async () => {
    request.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({ reservations: [] });
    render(<AdminTimetable today="2026-11-24" onExpired={jest.fn()} />);
    expect(await screen.findByRole('alert')).toHaveTextContent('Impossible de charger');
    fireEvent.click(screen.getByRole('button', { name: 'Réessayer' }));
    expect(await screen.findByText('Aucune réservation confirmée cette semaine.')).toBeInTheDocument();
});

test('switches to confirmed bookings across all dates, grouped by scheduled day, and keeps the scope on page two', async () => {
    const row = { ...event, date: '2025-11-24', heure_debut: '09:00:00', heure_fin: '10:30:00', statut: 'confirmee' };
    request.mockResolvedValueOnce({ reservations: [] }).mockResolvedValueOnce({ reservations: [row, { ...row, id: 2, date: '2027-02-02' }], pagination: { last_page: 2 } })
        .mockResolvedValueOnce({ reservations: [{ ...row, date: '2028-02-02' }], pagination: { last_page: 2 } });
    render(<AdminTimetable today="2026-11-24" onExpired={jest.fn()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Toutes les dates' }));
    await screen.findByRole('heading', { name: /24 novembre 2025/ });
    expect(screen.getByRole('heading', { name: /2 février 2027/ })).toBeInTheDocument();
    expect(screen.getAllByText('Analyse')).toHaveLength(2);
    expect(screen.getAllByText('09:00 – 10:30')).toHaveLength(2);
    expect(screen.getAllByText('Salle : A-102')).toHaveLength(2);
    expect(screen.getAllByText('Enseignant : Sara Benali')).toHaveLength(2);
    expect(request).toHaveBeenCalledWith('/api/reservations?page=1&per_page=10&statut=confirmee', expect.anything());
    fireEvent.click(screen.getByRole('button', { name: 'Suivant' }));
    await screen.findByRole('heading', { name: /2 février 2028/ });
    expect(request).toHaveBeenLastCalledWith('/api/reservations?page=2&per_page=10&statut=confirmee', expect.anything());
});
