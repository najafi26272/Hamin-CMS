/* جاوااسکریپت سایت عمومی هامین (بدون وابستگی) */
(function () {
    'use strict';

    const profile = document.querySelector('.site-profile');
    if (profile) {
        document.addEventListener('click', (event) => {
            if (!profile.contains(event.target)) profile.open = false;
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && profile.open) {
                profile.open = false;
                profile.querySelector('summary').focus();
            }
        });
    }

    // ---------- منوی موبایل و زیرمنوها ----------
    const nav = document.querySelector('.site-nav');
    const toggle = document.querySelector('.nav-toggle');

    if (toggle && nav) {
        toggle.addEventListener('click', () => {
            const open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open);
        });
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.has-dropdown .dropdown-toggle, .has-dropdown > button');
        if (btn) {
            e.preventDefault();
            e.stopPropagation();
            const item = btn.closest('.has-dropdown');
            const open = !item.classList.contains('open');
            document.querySelectorAll('.has-dropdown.open').forEach((el) => {
                el.classList.remove('open');
                el.querySelector('.dropdown-toggle, :scope > button')?.setAttribute('aria-expanded', 'false');
            });
            item.classList.toggle('open', open);
            btn.setAttribute('aria-expanded', open);
            return;
        }

        if (!e.target.closest('.has-dropdown')) {
            document.querySelectorAll('.has-dropdown.open').forEach((el) => {
                el.classList.remove('open');
                el.querySelector('.dropdown-toggle, :scope > button')?.setAttribute('aria-expanded', 'false');
            });
        }
    });

    // ---------- اسلایدر ----------
    document.querySelectorAll('[data-slider]').forEach((slider) => {
        const slides = slider.querySelectorAll('.slide');
        const dots = slider.querySelectorAll('.slider-dots button');
        if (slides.length < 2) return;

        let index = 0;
        let timer = null;

        const go = (i) => {
            index = (i + slides.length) % slides.length;
            slides.forEach((s, n) => s.classList.toggle('active', n === index));
            dots.forEach((d, n) => d.classList.toggle('active', n === index));
        };
        const start = () => { stop(); timer = setInterval(() => go(index + 1), 6000); };
        const stop = () => timer && clearInterval(timer);

        dots.forEach((dot, n) => dot.addEventListener('click', () => { go(n); start(); }));
        slider.querySelector('.slider-arrow.next')?.addEventListener('click', () => { go(index + 1); start(); });
        slider.querySelector('.slider-arrow.prev')?.addEventListener('click', () => { go(index - 1); start(); });
        slider.addEventListener('mouseenter', stop);
        slider.addEventListener('mouseleave', start);

        // کشیدن با انگشت در موبایل (راست‌چین: کشیدن به راست = بعدی)
        let x0 = null;
        slider.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; stop(); }, {passive: true});
        slider.addEventListener('touchend', (e) => {
            if (x0 === null) return;
            const dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) go(index + (dx > 0 ? 1 : -1));
            x0 = null;
            start();
        });

        start();
    });

    // ---------- کارت‌های صوتی ----------
    const format = (s) => {
        if (!isFinite(s)) return '0:00';
        const m = Math.floor(s / 60);
        return m + ':' + String(Math.floor(s % 60)).padStart(2, '0');
    };

    const initAudioCards = (root = document) => {
        root.querySelectorAll('[data-audio-card]').forEach((card) => {
            if (card.dataset.audioBound) return;
            card.dataset.audioBound = '1';

            const audio = card.querySelector('audio');
            const btn = card.querySelector('.audio-play');
            const wave = card.querySelector('.wave');
            const time = card.querySelector('.audio-time');
            const current = card.querySelector('.audio-current'); // فقط در پخش‌کننده صفحه مطلب
            if (!audio || !btn) return;

            // در پخش‌کننده بزرگ: زمان سپری‌شده جدا و مدت کل ثابت نمایش داده می‌شود
            if (current) {
                audio.addEventListener('timeupdate', () => (current.textContent = format(audio.currentTime)));
            }

            btn.addEventListener('click', () => {
                if (audio.paused) {
                    // فقط یک صدا در هر لحظه پخش شود
                    document.querySelectorAll('[data-audio-card] audio').forEach((a) => {
                        if (a !== audio && !a.paused) a.pause();
                    });
                    audio.play();
                } else {
                    audio.pause();
                }
            });

            audio.addEventListener('play', () => card.classList.add('playing'));
            audio.addEventListener('pause', () => card.classList.remove('playing'));
            audio.addEventListener('loadedmetadata', () => time && (time.textContent = format(audio.duration)));
            audio.addEventListener('timeupdate', () => {
                const p = audio.duration ? (audio.currentTime / audio.duration) * 100 : 0;
                wave && wave.style.setProperty('--progress', p + '%');
                if (time && !current) time.textContent = format(audio.paused ? audio.duration : audio.currentTime);
            });
            audio.addEventListener('ended', () => wave && wave.style.setProperty('--progress', '0%'));

            // جابه‌جایی با کلیک روی موج (موج چپ‌به‌راست است)
            wave?.addEventListener('click', (e) => {
                if (!audio.duration) return;
                const r = wave.getBoundingClientRect();
                audio.currentTime = ((e.clientX - r.left) / r.width) * audio.duration;
            });
        });
    };

    initAudioCards();

    document.querySelectorAll('[data-load-more]').forEach((btn) => {
        let loading = false;

        btn.addEventListener('click', async (e) => {
            const target = document.querySelector(btn.dataset.target);
            if (!target) return;

            e.preventDefault();
            if (loading) return;
            loading = true;

            const originalText = btn.textContent;
            btn.textContent = 'در حال بارگذاری...';
            btn.classList.add('is-loading');

            try {
                const res = await fetch(btn.href, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                if (!res.ok) throw new Error('load failed');

                const data = await res.json();
                if (data.html) {
                    target.insertAdjacentHTML('beforeend', data.html);
                    initAudioCards(target);
                }

                if (data.next_url) {
                    btn.href = data.next_url;
                    btn.textContent = originalText;
                } else {
                    btn.closest('.load-more-wrap')?.remove();
                }
            } catch (err) {
                window.location.href = btn.href;
            } finally {
                loading = false;
                btn.classList.remove('is-loading');
            }
        });
    });

    // ---------- مدت صوت یا ویدیو در «مشخصات اثر» ----------
    const durationBox = document.querySelector('[data-media-duration]');
    const mainMedia = document.querySelector('.post-article audio, .post-article video');

    if (durationBox && mainMedia) {
        const show = () => {
            const s = Math.round(mainMedia.duration);
            if (!isFinite(s)) return;
            const h = Math.floor(s / 3600);
            const m = Math.floor((s % 3600) / 60);
            durationBox.textContent = (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s % 60).padStart(2, '0');
        };
        mainMedia.readyState >= 1 ? show() : mainMedia.addEventListener('loadedmetadata', show);
    }

    // ---------- لایک و ذخیره آثار هنری ----------
    const handleReaction = async (btn) => {
        if (btn.dataset.loading === '1') return;
        btn.dataset.loading = '1';

        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (res.status === 401) {
                btn.dataset.auth = '0';
                window.__pendingAuthAction = () => handleReaction(btn);
                window.openAuthDialog?.('برای لایک و ذخیره آثار باید وارد حساب کاربری خود شوید.');
                return;
            }

            if (!res.ok) return;
            const data = await res.json();

            if (btn.dataset.reactionBtn === 'like') {
                btn.classList.toggle('is-active', !!data.liked);
                btn.setAttribute('aria-pressed', data.liked ? 'true' : 'false');
                const countEl = btn.querySelector('[data-like-count]');
                if (countEl && typeof data.count === 'number') {
                    countEl.textContent = new Intl.NumberFormat('en-US').format(data.count);
                }
            } else {
                btn.classList.toggle('is-active', !!data.bookmarked);
                btn.setAttribute('aria-pressed', data.bookmarked ? 'true' : 'false');
                const labelEl = btn.querySelector('.reaction-label');
                if (labelEl) {
                    labelEl.textContent = data.bookmarked ? 'ذخیره شد' : 'ذخیره';
                }
            }
        } finally {
            btn.dataset.loading = '0';
        }
    };

    document.querySelectorAll('[data-reaction-btn]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.dataset.auth !== '1') {
                window.__pendingAuthAction = () => handleReaction(btn);
                window.openAuthDialog?.('برای لایک و ذخیره آثار باید وارد حساب کاربری خود شوید.');
                return;
            }
            handleReaction(btn);
        });
    });

    document.querySelectorAll('[data-artwork-gallery]').forEach((gallery) => {
        const mainImg = gallery.querySelector('[data-gallery-main]');
        const mainLink = gallery.querySelector('.artwork-gallery-main');
        const thumbs = gallery.querySelectorAll('[data-gallery-thumb]');
        if (!mainImg || !thumbs.length) return;

        thumbs.forEach((btn) => {
            btn.addEventListener('click', () => {
                const url = btn.dataset.galleryThumb;
                if (!url) return;

                mainImg.src = url;
                if (mainLink) mainLink.href = url;
                thumbs.forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
            });
        });
    });

    // ---------- کپی لینک ----------
    const copyText = async (text) => {
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(text);
                return true;
            } catch (e) {
            }
        }
        try {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            const ok = document.execCommand('copy');
            document.body.removeChild(ta);
            return ok;
        } catch (e) {
            return false;
        }
    };

    document.querySelectorAll('[data-copy]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const label = btn.querySelector('span');
            const ok = await copyText(btn.dataset.copy);
            if (!ok) {
                window.prompt('لینک را کپی کنید:', btn.dataset.copy);
                return;
            }
            btn.classList.add('copied');
            if (label) label.textContent = 'کپی شد';
            setTimeout(() => {
                btn.classList.remove('copied');
                if (label) label.textContent = 'کپی لینک';
            }, 2000);
        });
    });

    const shareNote = document.querySelector('[data-share-note]');
    let shareNoteTimer = null;

    const showShareNote = (text) => {
        if (!shareNote) return;
        shareNote.textContent = text;
        shareNote.hidden = false;
        clearTimeout(shareNoteTimer);
        shareNoteTimer = setTimeout(() => {
            shareNote.hidden = true;
        }, 6000);
    };

    document.querySelectorAll('[data-share-fallback]').forEach((link) => {
        link.addEventListener('click', async (e) => {
            const appName = link.dataset.shareFallback || 'پیام‌رسان';
            const url = link.dataset.shareUrl || window.location.href;
            const title = link.dataset.shareTitle || document.title;
            const shareText = title + '\n' + url;
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

            if (isMobile && typeof navigator.share === 'function') {
                e.preventDefault();
                try {
                    await navigator.share({ title, text: title, url });
                    return;
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                }
                const copied = await copyText(shareText);
                if (copied) {
                    showShareNote('عنوان و لینک مطلب کپی شد؛ در ' + appName + ' جای‌گذاری (Paste) کنید.');
                }
                window.open(link.href, '_blank', 'noopener');
                return;
            }

            copyText(shareText).then((copied) => {
                if (copied) {
                    showShareNote('عنوان و لینک مطلب کپی شد؛ در ' + appName + ' جای‌گذاری (Paste) کنید.');
                }
            });
        });
    });
})();
