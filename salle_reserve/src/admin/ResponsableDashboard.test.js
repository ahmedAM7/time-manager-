import { fireEvent, render, screen, within } from '@testing-library/react';
import App from '../App';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn(), login: jest.fn() }));

const booking = { id: 8, statut: 'confirmee', date: '2099-01-01', heure_debut: '10:00:00', heure_fin: '11:00:00',
    salle: { id: 1, nom: 'A1', statut: 'disponible' }, enseignant: { id: 2, prenom: 'Sara', nom: 'Benali', actif: true }, cours: { id: 3, nom: 'Math' } };
const page = (key, items, last = 1) => ({ [key]: items, pagination: { total: items.length, last_page: last } });
const click = label => fireEvent.click(screen.getByRole('button', { name: label }));

beforeEach(() => {
    request.mockReset();
    window.history.replaceState(null, '', '/');
    request.mockImplementation(url => {
        if (url === '/api/user') return Promise.resolve({ username: 'planner', role: 'responsable' });
        if (url.startsWith('/api/timetable')) return Promise.resolve({ reservations: [] });
        if (url.startsWith('/api/reservations')) return Promise.resolve(page('reservations', [booking]));
        if (url.startsWith('/api/salles')) return Promise.resolve(page('salles', [{ ...booking.salle, localisation: 'Bloc A', capacite: 40 }]));
        if (url.startsWith('/api/enseignants')) return Promise.resolve(page('enseignants', [{ ...booking.enseignant, email: 'sara@example.test' }]));
        if (url.startsWith('/api/cours')) return Promise.resolve(page('cours', [booking.cours]));
        return Promise.reject(new Error('Unexpected request'));
    });
});

test('responsable session sees today and the weekly timetable', async () => {
    render(<App />);
    expect(await screen.findByText('Espace responsable de planning')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Comptes' })).not.toBeInTheDocument();
    expect(window.location.pathname).toBe('/dashboard/responsable');
    expect(await screen.findByText('Réservations du jour')).toBeInTheDocument();
    click('Emploi du temps');
    expect(await screen.findByRole('button', { name: 'Vue par semaine' })).toHaveAttribute('aria-pressed', 'true');
    expect(await screen.findByText('Aucune réservation confirmée cette semaine.')).toBeInTheDocument();
});

test('directories support searching and filters without exposing management buttons', async () => {
    render(<App />); await screen.findByText('Espace responsable de planning');
    click('Salles'); await screen.findByText('A1');
    expect(screen.queryByRole('button', { name: /Ajouter une salle|Modifier A1|Supprimer A1/ })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Nom ou localisation'), { target: { value: 'Bloc' } });
    fireEvent.change(screen.getByLabelText('Capacité minimale'), { target: { value: '30' } });
    click('Rechercher');
    expect(request).toHaveBeenCalledWith(expect.stringContaining('search=Bloc'), expect.anything());
    expect(request).toHaveBeenCalledWith(expect.stringContaining('min_capacite=30'), expect.anything());
    click('Enseignants'); await screen.findByText('sara@example.test');
    expect(within(screen.getByRole('table', { name: 'Enseignants' })).queryByRole('columnheader', { name: 'Actions' })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Nom, prénom ou e-mail'), { target: { value: 'sara@example.test' } }); click('Rechercher');
    expect(request).toHaveBeenCalledWith(expect.stringContaining('search=sara%40example.test'), expect.anything());
    click('Cours'); await screen.findByRole('table', { name: 'Cours' });
    expect(screen.queryByRole('button', { name: /Ajouter un cours|Modifier Math|Supprimer Math/ })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Rechercher par nom'), { target: { value: 'Math' } }); click('Rechercher');
    await screen.findByRole('table', { name: 'Cours' });
    expect(request).toHaveBeenCalledWith(expect.stringContaining('search=Math'), expect.anything());
});

test('responsable can access creation and edit and cancel another users future reservation', async () => {
    render(<App />); await screen.findByText('Espace responsable de planning');
    click('+ Nouvelle réservation');
    expect(await screen.findByRole('group', { name: 'Nouvelle réservation' })).toBeInTheDocument();
    click('Annuler'); await screen.findByText('Réservations du jour');
    click('Réservations'); await screen.findByText('01/01/2099');
    click('Modifier'); expect(await screen.findByRole('group', { name: 'Modifier la réservation' })).toBeInTheDocument();
    expect(screen.getByLabelText('Salle')).toHaveValue('1');
    fireEvent.change(screen.getByLabelText('Heure de fin'), { target: { value: '11:30' } });
    request.mockResolvedValueOnce({ message: 'Réservation modifiée.' });
    click('Enregistrer les modifications');
    await screen.findByText('Réservation modifiée.');
    expect(request).toHaveBeenCalledWith('/api/reservations/8', expect.objectContaining({ method: 'PUT' }));
    await screen.findByText('01/01/2099'); click('Annuler');
    request.mockResolvedValueOnce({ message: 'Réservation annulée.' });
    click('Confirmer l’annulation'); await screen.findByText('Réservation annulée.');
    expect(request).toHaveBeenCalledWith('/api/reservations/8/cancel', { method: 'PATCH' });
});
