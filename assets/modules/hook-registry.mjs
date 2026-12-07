export function createHookRegistry() {
    const hooks = Object.create(null);

    return {
        add(key, hook) {
            hooks[key] = hook;
        },

        run() {
            // Snapshot the keys, not the callbacks: replacements made by an
            // earlier hook take effect immediately, additions on the next run.
            for (const key of Object.keys(hooks)) {
                hooks[key]();
            }
        }
    };
}
