import { useEffect, useState } from 'react';

export default function useCurrentMinute() {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        let timer;
        function tick() {
            const date = new Date();
            setNow(date);
            timer = setTimeout(tick, 60000 - date.getTime() % 60000);
        }
        tick();
        return () => clearTimeout(timer);
    }, []);
    return now;
}
