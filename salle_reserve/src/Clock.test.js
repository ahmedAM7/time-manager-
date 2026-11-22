import { render } from '@testing-library/react';
import Clock, { clockAngles } from './Clock';

test('clock displays AETERNUM without the previous caption', () => {
    const { container } = render(<Clock />);
    expect(container).toHaveTextContent('AETERNUM');
    expect(container).not.toHaveTextContent('TIME MANAGER');
    expect(container).not.toHaveTextContent('CASABLANCA');
    expect(container).not.toHaveTextContent('LE TEMPS, PRÉCIEUSEMENT ORGANISÉ');
});

test('clock hands show Casablanca time including fractional seconds', () => {
    const angles = clockAngles(new Date('2027-01-15T11:30:15.500Z'));
    expect(angles.second).toBeCloseTo(93);
    expect(angles.minute).toBeCloseTo(181.55);
    expect(angles.hour).toBeCloseTo(15.1291667);
});

test('clock uses the Casablanca offset for the date, not a fixed offset', () => {
    const winter = clockAngles(new Date('2026-01-15T11:00:00Z'));
    const ramadan = clockAngles(new Date('2026-02-25T11:00:00Z'));
    expect(winter.hour).toBe(0);
    expect(ramadan.hour).toBe(330);
});
