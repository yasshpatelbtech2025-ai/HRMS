/*
 * Recruitment › Resume › Upload resumes: any number of files, picked or dropped, sent one at a time
 * (so no upload is too big for the server), each showing whether it was added, already there, or refused.
 * When the server asks to slow down (429), it waits and tries the same file again.
 */
const ACCEPTED = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
const MAX_BYTES = 10 * 1024 * 1024;

export function resumeUpload({ url, token }) {
    return {
        items: [],
        running: false,
        done: false,

        add(fileList) {
            for (const file of fileList) {
                if (this.items.length >= 500) break;
                if (this.items.some((item) => item.file.name === file.name && item.file.size === file.size)) continue;
                const extension = file.name.split('.').pop().toLowerCase();
                const problem = !ACCEPTED.includes(extension)
                    ? 'Only PDF, Word (.doc, .docx) and photo (.jpg, .png) files can be added.'
                    : file.size > MAX_BYTES ? 'A resume can be up to 10 MB.' : null;
                this.items.push({ file, name: file.name, state: problem ? 'refused' : 'waiting', message: problem, url: null });
            }
            this.done = false;
        },

        remove(index) {
            if (!this.running) this.items.splice(index, 1);
        },

        get waiting() {
            return this.items.filter((item) => item.state === 'waiting').length;
        },

        get counts() {
            const count = (state) => this.items.filter((item) => item.state === state).length;
            return { added: count('added'), duplicate: count('duplicate'), refused: count('refused') };
        },

        async start() {
            if (this.running) return;
            this.running = true;
            for (const item of this.items) {
                if (item.state !== 'waiting') continue;
                item.state = 'sending';
                await this.send(item);
            }
            this.running = false;
            this.done = true;
        },

        async send(item, attempt = 1) {
            const body = new FormData();
            body.append('file', item.file);
            body.append('_token', token);
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                    credentials: 'same-origin',
                });
                if (response.status === 429 && attempt <= 5) {
                    const wait = Number(response.headers.get('Retry-After')) || 10;
                    item.message = `Waiting ${wait} s…`;
                    await new Promise((resolve) => setTimeout(resolve, wait * 1000));
                    return this.send(item, attempt + 1);
                }
                const data = await response.json().catch(() => ({}));
                if (response.ok) {
                    item.state = data.status === 'duplicate' ? 'duplicate' : 'added';
                    item.name = data.name || item.name;
                    item.message = data.message || null;
                    item.url = data.url || null;
                    item.check = data.read && data.read !== 'read';
                } else {
                    item.state = 'refused';
                    item.message = data.errors ? Object.values(data.errors).flat()[0] : data.message || `Not added (error ${response.status}).`;
                }
            } catch (error) {
                item.state = 'refused';
                item.message = 'Not sent: check the connection and try again.';
            }
        },

        retryRefused() {
            this.items.forEach((item) => {
                if (item.state === 'refused' && item.message?.startsWith('Not sent')) {
                    item.state = 'waiting';
                    item.message = null;
                }
            });
            this.start();
        },
    };
}
