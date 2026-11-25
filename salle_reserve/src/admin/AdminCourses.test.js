import { fireEvent, render, screen } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const course = { id: 9, nom: 'Analyse', description: 'Introduction aux limites' };
const listing = (cours, last_page = 1) => ({ cours, pagination: { last_page } });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const fill = (name, value) => fireEvent.change(screen.getByLabelText(name), { target: { value } });

async function openCourses() {
    request.mockReset().mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } }).mockResolvedValueOnce(listing([course]));
    render(<AdminDashboard username="admin" onExpired={jest.fn()} />);
    click('Cours'); await screen.findByText('Analyse');
}

test('keeps course-name search on subsequent pages and resets to the unfiltered list', async () => {
    await openCourses();
    request.mockResolvedValueOnce(listing([course], 2)).mockResolvedValueOnce(listing([{ ...course, nom: 'Analyse II' }], 2));
    fill('Rechercher par nom', ' Analyse '); click('Rechercher');
    fireEvent.click(await screen.findByRole('button', { name: 'Suivant' }));
    await screen.findByText('Analyse II');
    const query = () => new URL(request.mock.calls.at(-1)[0], 'http://localhost').searchParams;
    expect(Object.fromEntries(query())).toEqual({ page: '2', per_page: '10', search: 'Analyse' });
    request.mockResolvedValueOnce(listing([])); click('Réinitialiser');
    await screen.findByText('Aucun cours trouvé.');
    expect(Object.fromEntries(query())).toEqual({ page: '1', per_page: '10' });
});

test('posts a course, preserves input after a validation error, and clears the optional description on edit', async () => {
    await openCourses(); click('+ Ajouter un cours');
    fill('Nom du cours', ' Analyse '); fill('Description (facultative)', course.description);
    request.mockRejectedValueOnce({ status: 422, fields: { nom: ['Invalid'] } }); click('Enregistrer');
    await screen.findByRole('alert');
    expect(screen.getByLabelText('Nom du cours')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByLabelText('Description (facultative)')).toHaveValue(course.description);
    request.mockResolvedValueOnce({ message: 'Cours créé avec succès.' }).mockResolvedValueOnce(listing([course]));
    click('Enregistrer'); await screen.findByText('Analyse');
    expect(request).toHaveBeenCalledWith('/api/cours', { method: 'POST', body: JSON.stringify({ nom: course.nom, description: course.description }) });
    click('Modifier Analyse'); fill('Description (facultative)', '');
    request.mockResolvedValueOnce({ message: 'Cours modifié avec succès.' }).mockResolvedValueOnce(listing([{ ...course, description: null }]));
    click('Enregistrer'); await screen.findByText('—');
    expect(request).toHaveBeenCalledWith('/api/cours/9', { method: 'PUT', body: JSON.stringify({ nom: course.nom, description: null }) });
});

test('requires confirmation and preserves a course when the API reports reservation history', async () => {
    await openCourses(); click('Supprimer Analyse'); click('Annuler');
    expect(request).toHaveBeenCalledTimes(2);
    const message = 'Ce cours ne peut pas être supprimé car il possède un historique de réservations.';
    request.mockRejectedValueOnce({ status: 409, message }).mockResolvedValueOnce(listing([course]));
    click('Supprimer Analyse'); click('Confirmer la suppression');
    expect(await screen.findByRole('alert')).toHaveTextContent(message);
    expect(await screen.findByText('Analyse')).toBeInTheDocument();
    request.mockResolvedValueOnce({ message: 'Cours supprimé avec succès.' }).mockResolvedValueOnce(listing([]));
    click('Supprimer Analyse'); click('Confirmer la suppression');
    await screen.findByText('Aucun cours trouvé.');
    expect(request).toHaveBeenCalledWith('/api/cours/9', { method: 'DELETE' });
    expect(screen.getByRole('status')).toHaveTextContent('Cours supprimé avec succès.');
});
