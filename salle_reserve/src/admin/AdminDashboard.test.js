import { act, fireEvent, render, screen } from '@testing-library/react';
import { request } from '../api';
import AdminDashboard from './AdminDashboard';

jest.mock('../api', () => ({ request: jest.fn() }));

const booking = {
    id: 4, date: '2026-11-24', heure_debut: '08:30:00', heure_fin: '09:45:00',
    salle: { nom: 'B-204' }, cours: { nom: 'Analyse' }, enseignant: { prenom: 'Sara', nom: 'Benali' }, statut: 'confirmee',
};
const page = (items, total = items.length) => ({ reservations: items, pagination: { total, last_page: Math.max(1, Math.ceil(total / 10)) } });
const query = () => new URL(request.mock.calls[request.mock.calls.length - 1][0], 'http://localhost').searchParams;
const show = (role = 'admin') => render(<AdminDashboard role={role} username={role} onExpired={jest.fn()} />);

beforeEach(() => request.mockReset());

test('an open history switches to Terminée at the Casablanca end time and keeps cancellations', async () => {
    jest.useFakeTimers().setSystemTime(new Date('2026-11-24T08:44:59Z'));
    try {
        request.mockResolvedValue(page([booking, { ...booking, id: 5, statut: 'annulee' }]));
        show();
        fireEvent.click(screen.getByRole('button', { name: 'Historique des réservations' }));
        await screen.findByText('Confirmée');
        act(() => jest.advanceTimersByTime(1000));
        expect(screen.getByText('Terminée')).toBeInTheDocument();
        expect(screen.getByText('Annulée')).toBeInTheDocument();
    } finally { jest.useRealTimers(); }
});

test('uses the Casablanca day across UTC midnight and pages through confirmed bookings', async () => {
    jest.useFakeTimers().setSystemTime(new Date('2026-11-23T23:30:00Z'));
    try {
        request.mockResolvedValueOnce(page([booking], 11)).mockResolvedValueOnce(page([{ ...booking, salle: { nom: 'A-102' } }], 11));
        show();
        expect(await screen.findByText('B-204')).toBeInTheDocument();
        expect(Object.fromEntries(query())).toEqual({ start_date: '2026-11-24', end_date: '2026-11-24', statut: 'confirmee', page: '1', per_page: '10' });
        expect(screen.getByText('08:30 – 09:45')).toBeInTheDocument();
        expect(screen.getByText('Sara Benali')).toBeInTheDocument();
        expect(screen.getByText('11 confirmées')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Emploi du temps' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Nouvelle réservation|^Réservations$|Voir toutes les réservations|^Modifier$|^Annuler$/ })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Suivant' }));
        expect(await screen.findByText('A-102')).toBeInTheDocument();
        expect(query().get('page')).toBe('2');
        expect(screen.getByRole('button', { name: 'Suivant' })).toBeDisabled();
    } finally { jest.useRealTimers(); }
});

test('shows a retryable error, then the empty state after a successful retry', async () => {
    request.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(page([]));
    show();
    expect(screen.getByRole('status')).toHaveTextContent('Chargement');
    expect(await screen.findByRole('alert')).toHaveTextContent('Impossible de charger');
    fireEvent.click(screen.getByRole('button', { name: 'Réessayer' }));
    expect(await screen.findByText('Aucune réservation confirmée aujourd’hui.')).toBeInTheDocument();
});

test('admin can open read-only history on an empty day and see cancelled reservations across dates', async () => {
    request.mockResolvedValueOnce(page([])).mockResolvedValueOnce(page([{ ...booking, statut: 'annulee' }]));
    show();
    await screen.findByText('Aucune réservation confirmée aujourd’hui.');
    fireEvent.click(screen.getByRole('button', { name: 'Historique des réservations' }));
    expect(await screen.findByText('Annulée')).toBeInTheDocument();
    expect(Object.fromEntries(query())).toEqual({ page: '1', per_page: '10' });
    expect(screen.queryByRole('columnheader', { name: 'Actions' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Nouvelle réservation/ })).not.toBeInTheDocument();
});

test('admin history displays an empty register when no bookings exist', async () => {
    request.mockResolvedValue(page([]));
    show();
    fireEvent.click(screen.getByRole('button', { name: 'Historique des réservations' }));
    expect(await screen.findByText('Aucune réservation enregistrée.')).toBeInTheDocument();
});

test('opens history without today’s filters and allows selecting cancelled bookings', async () => {
    request.mockResolvedValue(page([]));
    show('responsable');
    await screen.findByText('Aucune réservation confirmée aujourd’hui.');
    fireEvent.click(screen.getByRole('button', { name: /Voir toutes les réservations/ }));
    await screen.findByText('Aucune réservation à afficher.');
    expect(Object.fromEntries(query())).toEqual({ page: '1', per_page: '10' });
    request.mockResolvedValue(page([{ ...booking, statut: 'annulee' }]));
    fireEvent.click(screen.getByRole('button', { name: 'Réservations annulées' }));
    expect(await screen.findByText('Annulée')).toBeInTheDocument();
    expect(Object.fromEntries(query())).toEqual({ statut: 'annulee', page: '1', per_page: '10' });
});

test('menu toggle exposes the navigation and closes after selecting a section', async () => {
    request.mockResolvedValue(page([]));
    show('responsable');
    const menu = screen.getByRole('button', { name: 'Menu' });
    expect(menu).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(menu);
    expect(menu).toHaveAttribute('aria-expanded', 'true');
    fireEvent.click(screen.getByRole('button', { name: 'Réservations' }));
    expect(menu).toHaveAttribute('aria-expanded', 'false');
    expect(await screen.findByText('Aucune réservation à afficher.')).toBeInTheDocument();
});
