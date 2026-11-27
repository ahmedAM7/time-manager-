import React, { useEffect, useState } from 'react';

const numerals = ['XII', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI'];
const formatter = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Africa/Casablanca', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
});

export function clockAngles(date) {
    const parts = Object.fromEntries(formatter.formatToParts(date).map(({ type, value }) => [type, value]));
    const seconds = Number(parts.second) + date.getMilliseconds() / 1000;
    const minutes = Number(parts.minute) + seconds / 60;
    return { second: seconds * 6, minute: minutes * 6, hour: (Number(parts.hour) % 12 + minutes / 60) * 30 };
}

export default function Clock({ sceneRef }) {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 100);
        return () => window.clearInterval(timer);
    }, []);

    const angles = clockAngles(now);
    return (
        <div ref={sceneRef} className="clock-scene" aria-hidden="true">
            <div className="clock-halo" />
            <svg className="clock-face" viewBox="0 0 700 700" fill="none">
                <defs>
                    <radialGradient id="clockFace"><stop stopColor="#1e1e1c" /><stop offset="1" stopColor="#090a0b" /></radialGradient>
                    <linearGradient id="clockGold" x1="0" y1="0" x2="1" y2="1"><stop stopColor="#f5e6b8" /><stop offset=".45" stopColor="#8d6d25" /><stop offset=".75" stopColor="#d4af37" /><stop offset="1" stopColor="#5c481d" /></linearGradient>
                </defs>
                <circle cx="350" cy="350" r="338" fill="#090a0b" stroke="url(#clockGold)" strokeWidth="8" />
                <circle cx="350" cy="350" r="326" stroke="#b6984c" strokeOpacity=".55" strokeWidth="2" />
                <circle cx="350" cy="350" r="316" fill="url(#clockFace)" stroke="url(#clockGold)" strokeWidth="3" />
                <circle cx="350" cy="350" r="272" stroke="#d4af37" strokeOpacity=".35" />
                <circle cx="350" cy="350" r="220" stroke="#d4af37" strokeOpacity=".25" />
                <circle cx="350" cy="350" r="205" stroke="#d4af37" strokeOpacity=".2" strokeDasharray="2 7" />
                {Array.from({ length: 60 }, (_, i) => (
                    <line key={i} x1="350" y1={i % 5 === 0 ? '41' : '47'} x2="350" y2={i % 5 === 0 ? '59' : '55'}
                        stroke="#d4af37" strokeOpacity={i % 5 === 0 ? '.9' : '.5'} strokeWidth={i % 5 === 0 ? '3' : '1'}
                        transform={`rotate(${i * 6} 350 350)`} />
                ))}
                {numerals.map((numeral, i) => {
                    const angle = i * Math.PI / 6;
                    return <text key={numeral} x={350 + 247 * Math.sin(angle)} y={350 - 247 * Math.cos(angle)}
                        textAnchor="middle" dominantBaseline="central" fill="#f5e6b8" fontFamily="Georgia, serif" fontSize="32" letterSpacing="1">{numeral}</text>;
                })}
                <text x="350" y="270" textAnchor="middle" fill="#d4af37" opacity=".62" fontFamily="Georgia, serif" fontSize="12" letterSpacing="4">AETERNUM</text>
                <path d="M350 175 L355 188 L350 201 L345 188 Z M175 350 L188 345 L201 350 L188 355 Z M525 350 L512 345 L499 350 L512 355 Z M350 525 L355 512 L350 499 L345 512 Z" fill="#d4af37" opacity=".5" />
                <g transform={`rotate(${angles.hour} 350 350)`}><path d="M346 372 L343 256 L350 219 L357 256 L354 372 Z" fill="#d4af37" stroke="#f5e6b8" strokeWidth="1" /></g>
                <g transform={`rotate(${angles.minute} 350 350)`}><path d="M347 383 L345 202 L350 166 L355 202 L353 383 Z" fill="#d4af37" stroke="#f5e6b8" strokeWidth="1" /></g>
                <g transform={`rotate(${angles.second} 350 350)`}><path d="M350 150 L350 398" stroke="#f5e6b8" strokeWidth="2" /><circle cx="350" cy="390" r="6" stroke="#f5e6b8" strokeWidth="2" /></g>
                <circle cx="350" cy="350" r="11" fill="#d4af37" /><circle cx="350" cy="350" r="5" fill="#f5e6b8" />
            </svg>
        </div>
    );
}
