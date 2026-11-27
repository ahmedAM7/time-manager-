import { fireEvent, render, screen } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import { request } from '../api';
import { canManage, casablancaMinute } from './reservationAccess';

jest.mock('../api', () => ({ request: jest.fn() }));
const booking = { id: 71, statut: 'confirmee', date: '2099-01-01', heure_debut: '10:00:00', heure_fin: '11:00:00',
    salle: { id: 52, nom: 'Amphi A', statut: 'disponible' }, enseignant: { id: 53, prenom: 'Sara', nom: 'Benali', actif: false }, cours: { id: 54, nom: 'Analyse' } };
const page = (key, items) => ({ [key]: items, pagination: { last_page: 1, total: items.length } });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
async function history(items) {
    request.mockReset().mockResolvedValueOnce(page('reservations', [])).mockResolvedValueOnce(page('reservations', items));
    render(<AdminDashboard role="responsable" username="planning" onExpired={jest.fn()} />);
    click('Réservations'); await screen.findByRole('table');
}

test('uses Casablanca time including the exact start minute and excludes cancelled bookings', () => {
    const now = casablancaMinute(new Date('2026-11-23T23:30:00Z'));
    expect(now).toBe('2026-11-24T00:30');
    expect(canManage({ ...booking, date: '2026-11-24', heure_debut: '00:30:00' }, now)).toBe(false);
    expect(canManage({ ...booking, date: '2026-11-24', heure_debut: '00:31:00' }, now)).toBe(true);
    expect(canManage({ ...booking, statut: 'annulee' }, now)).toBe(false);
});

test('prefills assigned records outside the first directory page and preserves edited times after a conflict', async () => {
    await history([booking]);
    request.mockResolvedValueOnce(page('salles', [])).mockResolvedValueOnce(page('enseignants', [])).mockResolvedValueOnce(page('cours', []));
    click('Modifier'); await screen.findByLabelText('Salle');
    expect(screen.getByLabelText('Salle')).toHaveValue('52'); expect(screen.getByLabelText('Enseignant')).toHaveValue('53');
    expect(screen.getByLabelText('Date')).toHaveValue(booking.date); expect(screen.getByLabelText('Heure de fin')).toHaveValue('11:00');
    fireEvent.change(screen.getByLabelText('Heure de début'), { target: { value: '10:15' } });
    request.mockRejectedValueOnce({ status: 422, fields: { salle_id: ['Salle déjà réservée.'] } });
    click('Enregistrer les modifications'); await screen.findByText('Salle déjà réservée.');
    expect(screen.getByLabelText('Heure de début')).toHaveValue('10:15');
    request.mockResolvedValueOnce({ message: 'Réservation modifiée.' }).mockResolvedValueOnce(page('reservations', [{ ...booking, heure_debut: '10:15:00' }]));
    click('Enregistrer les modifications'); await screen.findByText('10:15 – 11:00');
    const [, options] = request.mock.calls.find(([url]) => url === '/api/reservations/71');
    expect(options.method).toBe('PUT'); expect(JSON.parse(options.body)).toEqual({ date: booking.date, salle_id: 52, enseignant_id: 53, cours_id: 54, heure_debut: '10:15', heure_fin: '11:00' });
});

test('read-only rows have no actions and cancellation requires confirmation naming the reservation', async () => {
    const initial = [booking, { ...booking, id: 72, date: '2020-01-01' }, { ...booking, id: 73, statut: 'annulee' }];
    await history(initial);
    expect(screen.getAllByText('Lecture seule')).toHaveLength(2);
    click('Annuler'); expect(screen.getByText(/01\/01\/2099/)).toHaveTextContent('10:00 – 11:00');
    request.mockResolvedValueOnce(page('reservations', initial)); click('Retour à la liste'); await screen.findByRole('table');
    expect(request.mock.calls.some(([, opts]) => opts?.method === 'PATCH')).toBe(false);
    click('Annuler'); request.mockResolvedValueOnce({ message: 'Réservation annulée.' }).mockResolvedValueOnce(page('reservations', [{ ...booking, statut: 'annulee' }]));
    click('Confirmer l’annulation'); await screen.findByText('Annulée');
    expect(request).toHaveBeenCalledWith('/api/reservations/71/cancel', { method: 'PATCH' });
    expect(screen.queryByRole('button', { name: 'Modifier' })).not.toBeInTheDocument();
});
