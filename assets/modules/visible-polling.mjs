export function pollWhileVisible({ document, setInterval, clearInterval }, seconds, callback) {
    let timer;
    function tick() {
        if (!document.hidden) {
            callback();
        }
    }

    function start() {
        timer = setInterval(tick, seconds * 1000);
    }

    function stop() {
        if (timer !== undefined) {
            clearInterval(timer);
            timer = undefined;
        }
    }

    function visibilityChanged() {
        if (document.hidden) {
            stop();
        } else if (timer === undefined) {
            start();
            tick();
        }
    }

    document.addEventListener('visibilitychange', visibilityChanged);
    if (!document.hidden) {
        start();
    }

    return () => {
        stop();
        document.removeEventListener('visibilitychange', visibilityChanged);
    };
}
