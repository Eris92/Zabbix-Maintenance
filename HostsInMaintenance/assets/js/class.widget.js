/* Hosts in Maintenance: scoped live search, deduplicated counters and clock. */
class WidgetHostsInMaintenance extends CWidget {
    onInitialize() {
        super.onInitialize();
        this._himFilter = '';
        this._himTimer = null;
    }

    onActivate() {
        this._himStartTimer();
    }

    onDeactivate() {
        this._himStopTimer();
    }

    onDestroy() {
        this._himStopTimer();
    }

    setContents(response) {
        super.setContents(response);
        const input = this._body.querySelector('.him-filter');
        if (input === null) {
            return;
        }
        input.value = this._himFilter;
        input.addEventListener('input', () => {
            this._himFilter = input.value;
            this._himUpdate();
        });
        this._himUpdate();
    }

    _himStartTimer() {
        this._himStopTimer();
        this._himTimer = setInterval(() => this._himUpdate(), 1000);
    }

    _himStopTimer() {
        if (this._himTimer !== null) {
            clearInterval(this._himTimer);
            this._himTimer = null;
        }
    }

    _himUpdate() {
        const root = this._body.querySelector('.him-dashboard');
        if (root === null) {
            return;
        }

        const now = Date.now() / 1000;
        const query = this._himFilter.trim().toLocaleLowerCase();
        const maintenanceIds = new Set();
        const hostIds = new Set();
        let visible = 0;

        for (const row of root.querySelectorAll('.him-entry')) {
            const stop = Number(row.dataset.stop);
            const seconds = Math.max(0, Math.ceil(stop - now));
            const isActive = Number.isFinite(stop) && seconds > 0;
            const matches = query === '' || (row.dataset.search ?? '').toLocaleLowerCase().includes(query);
            row.hidden = !isActive || !matches;

            if (!isActive) {
                continue;
            }

            const countdown = row.querySelector('.him-remaining');
            if (countdown !== null) {
                const minutes = Math.ceil(seconds / 60);
                countdown.textContent = minutes >= 60
                    ? String(Math.floor(minutes / 60)) + 'h ' + String(minutes % 60) + 'min'
                    : String(minutes) + 'min';
                countdown.classList.toggle('him-warning', seconds < 1800);
                countdown.classList.toggle('him-ok', seconds >= 1800);
            }

            if (!matches) {
                continue;
            }

            visible++;
            maintenanceIds.add(row.dataset.maintenanceId);
            for (const hostId of (row.dataset.hostIds ?? '').split(',')) {
                if (hostId !== '') {
                    hostIds.add(hostId);
                }
            }
        }

        root.querySelector('.him-maintenance-count').textContent = String(maintenanceIds.size);
        root.querySelector('.him-host-count').textContent = String(hostIds.size);

        const empty = root.querySelector('.him-empty');
        if (empty !== null) {
            empty.hidden = visible > 0;
            empty.textContent = query !== '' && visible === 0
                ? 'Brak wynikow dla filtra.'
                : 'Brak aktywnych maintenance.';
        }
    }
}
