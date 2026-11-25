import { fireEvent, render, screen } from '@testing-library/react';
import TeacherDashboard from './TeacherDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const item = { id: 1, heure_debut: '09:00:00', heure_fin: '10:30:00', salle: { nom: 'A1' }, cours: { nom: 'Math' } };
const page = (reservations, total, last_page) => ({ reservations, pagination: { total, last_page } });

beforeEach(() => request.mockReset());

test('loads Casablanca today, supports pagination and does not offer other teachers management', async () => {
    jest.useFakeTimers().setSystemTime(new Date('2026-11-23T23:30:00Z'));
    try {
        request.mockResolvedValueOnce(page([item], 11, 2)).mockResolvedValueOnce(page([{ ...item, id: 2, cours: { nom: 'Physique' } }], 11, 2));
        render(<TeacherDashboard username="sara" onExpired={jest.fn()} onLogout={jest.fn()} />);
        expect(await screen.findByText('Math')).toBeInTheDocument();
        expect(screen.getByText('09:00 – 10:30')).toBeInTheDocument();
        expect(screen.getByText('11 confirmées')).toBeInTheDocument();
        expect(request).toHaveBeenCalledWith('/api/mes-reservations?page=1&per_page=10&start_date=2026-11-24&end_date=2026-11-24&statut=confirmee', expect.anything());
        expect(screen.queryByRole('button', { name: 'Modifier' })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Suivant' }));
        expect(await screen.findByText('Physique')).toBeInTheDocument();
        expect(request).toHaveBeenLastCalledWith(expect.stringContaining('page=2'), expect.anything());
        fireEvent.click(screen.getByRole('button', { name: 'Menu' }));
        expect(screen.getByRole('button', { name: 'Se déconnecter' })).toBeInTheDocument();
    } finally { jest.useRealTimers(); }
});

test('offers retry for an error and clearly shows an empty day', async () => {
    request.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(page([], 0, 1));
    render(<TeacherDashboard username="sara" onExpired={jest.fn()} />);
    expect(await screen.findByRole('alert')).toHaveTextContent('Impossible de charger vos cours.');
    fireEvent.click(screen.getByRole('button', { name: 'Réessayer' }));
    expect(await screen.findByText('Aucun cours confirmé pour aujourd’hui.')).toBeInTheDocument();
});

test('teachers can view the shared timetable, search the directories and add a course', async () => {
    jest.useFakeTimers().setSystemTime(new Date('2026-11-24T12:00:00Z'));
    try {
    const event = { id: 2, start: '2026-11-24T09:00:00', end: '2026-11-24T10:30:00', salle: { id: 3, nom: 'A1' }, enseignant: { id: 4, nom: 'Benali', prenom: 'Sara' }, cours: { nom: 'Math' } };
    request.mockImplementation(url => {
        if (url.startsWith('/api/mes-reservations')) return Promise.resolve(page([], 0, 1));
        if (url.startsWith('/api/timetable')) return Promise.resolve({ reservations: [event] });
        if (url.startsWith('/api/reservations')) return Promise.resolve(page([{ ...item, date: '2026-11-24', enseignant: event.enseignant }], 1, 1));
        if (url.startsWith('/api/salles')) return Promise.resolve({ salles: [{ id: 3, nom: 'A1', localisation: 'Bloc A', capacite: 30, statut: 'disponible' }], pagination: { last_page: 1 } });
        if (url.startsWith('/api/cours')) return Promise.resolve({ cours: [{ id: 1, nom: 'Math', description: 'Analyse' }], pagination: { last_page: 1 } });
        return Promise.reject(new Error('Unexpected request'));
    });
    render(<TeacherDashboard username="youssef" onExpired={jest.fn()} />);
    await screen.findByText('Aucun cours confirmé pour aujourd’hui.');
    fireEvent.click(screen.getByRole('button', { name: 'Emploi du temps' }));
    expect(await screen.findByRole('button', { name: /Math, A1, Sara Benali/ })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Toutes les dates' }));
    expect(await screen.findByText('Enseignant : Sara Benali')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Vue par jour' }));
    expect(await screen.findByText('Salle')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Salles' }));
    await screen.findByText('Bloc A');
    expect(screen.queryByRole('button', { name: /Ajouter une salle|Modifier A1|Supprimer A1/ })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Nom ou localisation'), { target: { value: 'Bloc' } });
    fireEvent.click(screen.getByRole('button', { name: 'Rechercher' }));
    await screen.findByText('Bloc A');
    expect(request).toHaveBeenCalledWith(expect.stringContaining('search=Bloc'), expect.anything());
    fireEvent.click(screen.getByRole('button', { name: 'Cours' }));
    await screen.findByText('Analyse');
    expect(screen.queryByRole('button', { name: /Nouvelle réservation/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Modifier Math|Supprimer Math/ })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Rechercher par nom'), { target: { value: 'Math' } });
    fireEvent.click(screen.getByRole('button', { name: 'Rechercher' }));
    await screen.findByText('Analyse');
    expect(request).toHaveBeenCalledWith(expect.stringContaining('search=Math'), expect.anything());
    fireEvent.click(screen.getByRole('button', { name: /Ajouter un cours/ }));
    fireEvent.change(screen.getByLabelText('Nom du cours'), { target: { value: 'Math II' } });
    const mine = { id: 2, nom: 'Math II', can_manage: true };
    request.mockResolvedValueOnce({ message: 'Cours créé avec succès.' }).mockResolvedValueOnce({ cours: [mine], pagination: { last_page: 1 } });
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));
    await screen.findByText('Math II');
    expect(request).toHaveBeenCalledWith('/api/cours', { method: 'POST', body: JSON.stringify({ nom: 'Math II', description: null }) });
    fireEvent.click(screen.getByRole('button', { name: 'Modifier Math II' }));
    fireEvent.change(screen.getByLabelText('Nom du cours'), { target: { value: 'Math III' } });
    request.mockResolvedValueOnce({ message: 'Cours modifié.' }).mockResolvedValueOnce({ cours: [{ ...mine, nom: 'Math III' }], pagination: { last_page: 1 } });
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Supprimer Math III' }));
    request.mockResolvedValueOnce({ message: 'Cours supprimé.' }).mockResolvedValueOnce({ cours: [], pagination: { last_page: 1 } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmer la suppression' }));
    await screen.findByText('Aucun cours trouvé.');
    expect(request).toHaveBeenCalledWith('/api/cours/2', { method: 'PUT', body: JSON.stringify({ nom: 'Math III', description: null }) });
    expect(request).toHaveBeenCalledWith('/api/cours/2', { method: 'DELETE' });
    } finally { jest.useRealTimers(); }
});
