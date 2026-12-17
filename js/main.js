/* ==========================================================================
   Лендинг психолога — основной скрипт (ES6+, без зависимостей)
   Модули:
   1. Шапка: тень при скролле
   2. Мобильное меню (бургер)
   3. Появление блоков при скролле (IntersectionObserver)
   4. FAQ: плавное раскрытие вопросов
   5. Форма заявки: валидация + отправка на php/send.php
   6. Прочее: текущий год в подвале
   ========================================================================== */
'use strict';

/* ---------- 1. Шапка: тень при скролле ---------- */
const header = document.getElementById('header');

if (header) {
    const onScroll = () => {
        header.classList.toggle('is-scrolled', window.scrollY > 8);
    };

    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

/* ---------- 2. Мобильное меню ---------- */
const burger = document.getElementById('burger');
const nav = document.getElementById('nav');

/* Всё, что остаётся под панелью, на время её открытия выпадает из фокуса и озвучки */
const background = document.querySelectorAll('#main, .footer, .skip-link');

const isOpen = () => Boolean(nav && nav.classList.contains('is-open'));

const closeMenu = (returnFocus = false) => {
    if (!nav || !burger || !isOpen()) return;
    nav.classList.remove('is-open');
    burger.setAttribute('aria-expanded', 'false');
    burger.setAttribute('aria-label', 'Открыть меню');
    // Блокируем корень: overflow-x: clip у html не даёт блокировке через body дойти до вьюпорта
    document.documentElement.classList.remove('nav-open');
    background.forEach((el) => { el.inert = false; });
    if (returnFocus) burger.focus({ preventScroll: true });
};

const openMenu = () => {
    nav.classList.add('is-open');
    burger.setAttribute('aria-expanded', 'true');
    burger.setAttribute('aria-label', 'Закрыть меню');
    document.documentElement.classList.add('nav-open');
    background.forEach((el) => { el.inert = true; });
    // Панель закрывает весь экран — фокус уходит внутрь неё
    const firstLink = nav.querySelector('a');
    if (firstLink) firstLink.focus({ preventScroll: true });
};

if (burger && nav) {
    burger.addEventListener('click', () => {
        if (isOpen()) closeMenu();
        else openMenu();
    });

    // Клик по ссылке в меню закрывает его (важно на мобильных)
    nav.addEventListener('click', (e) => {
        if (e.target.closest('a')) closeMenu(true);
    });

    // Esc закрывает меню и возвращает фокус на кнопку (только если оно открыто)
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isOpen()) closeMenu(true);
    });

    // Меню раскрылось на весь экран → при ресайзе до десктопа не оставляем
    // заблокированный скролл и «висящее» открытое состояние
    const desktop = window.matchMedia('(min-width: 1024px)');
    desktop.addEventListener('change', (e) => {
        if (e.matches) closeMenu();
    });
}

/* ---------- 3. Появление блоков при скролле ---------- */
const revealItems = document.querySelectorAll('.reveal');

// Если браузер не поддерживает IO или пользователь отключил анимации — показываем всё сразу
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (!('IntersectionObserver' in window) || reducedMotion) {
    revealItems.forEach((el) => el.classList.add('is-visible'));
} else {
    const STAGGER_MS = 60;  // шаг между блоками, вошедшими в кадр одновременно
    const STAGGER_MAX = 4;  // дальше четвёртого шаг не растёт — длинный ряд не «тянется»

    const observer = new IntersectionObserver((entries) => {
        const shown = entries.filter((entry) => entry.isIntersecting);
        shown.forEach((entry, i) => {
            entry.target.style.setProperty('--reveal-delay', `${Math.min(i, STAGGER_MAX) * STAGGER_MS}ms`);
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target); // анимируем один раз
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px' });

    revealItems.forEach((el) => observer.observe(el));
}

/* ---------- 4. FAQ: плавное раскрытие ---------- */
/* Штатный <details> раскрывается скачком. Клик по <summary> перехватываем и анимируем высоту:
   при открытии ответ сразу есть в разметке (иначе мигнёт), при закрытии исчезает только в конце.
   Без Web Animations API или при «уменьшить движение» остаётся штатное поведение */
const FAQ_DURATION = 360;                         // = --dur-menu в style.css
const FAQ_EASING = 'cubic-bezier(.52, 0, .61, .99)'; // = --ease-move в style.css
const faqAnims = new WeakMap(); // незавершённая анимация раскрытия по элементу

/** Высота свёрнутого <details>: summary плюс рамки и внутренние отступы самого вопроса. */
const closedHeight = (item, summary) => {
    const cs = getComputedStyle(item);
    return summary.offsetHeight
        + parseFloat(cs.paddingTop) + parseFloat(cs.paddingBottom)
        + parseFloat(cs.borderTopWidth) + parseFloat(cs.borderBottomWidth);
};

if (Element.prototype.animate && !reducedMotion) {
    document.querySelectorAll('.faq-item').forEach((item) => {
        const summary = item.querySelector('summary');
        if (!summary) return;

        summary.addEventListener('click', (e) => {
            e.preventDefault(); // штатное мгновенное раскрытие отменяем — раскрываем сами

            // Клик во время анимации: разворачиваем её с той высоты, которая видна сейчас.
            // Блок, который ещё закрывается, снова открываем — цель противоположна прошлому клику
            const from = item.getBoundingClientRect().height;
            const running = faqAnims.get(item);
            if (running) running.anim.cancel();

            const closing = running ? !running.closing : item.open;
            let to;
            if (closing) {
                to = closedHeight(item, summary);
            } else {
                item.open = true;
                to = item.offsetHeight;
            }

            const anim = item.animate(
                [{ height: `${from}px` }, { height: `${to}px` }],
                { duration: FAQ_DURATION, easing: FAQ_EASING, fill: 'forwards' }
            );
            faqAnims.set(item, { anim, closing });
            anim.onfinish = () => {
                faqAnims.delete(item);
                // Закрытый вид держим до конца: ответ убираем из разметки только теперь
                if (closing) item.open = false;
                anim.cancel(); // снимаем фиксированную высоту — дальше блок живёт своей
            };
        });
    });
}

/* ---------- 5. Форма заявки ---------- */
const form = document.getElementById('lead-form');
const statusEl = document.getElementById('form-status');

/**
 * Показывает ошибку под полем и вешает класс has-error + aria-invalid.
 * @param {HTMLInputElement|HTMLTextAreaElement} input
 * @param {string} message
 */
const showError = (input, message) => {
    const field = input.closest('.form__field');
    const errorEl = field ? field.querySelector('.form__error') : null;
    if (field) field.classList.add('has-error');
    input.setAttribute('aria-invalid', 'true');
    if (errorEl) errorEl.textContent = message;
};

const clearError = (input) => {
    const field = input.closest('.form__field');
    if (field) field.classList.remove('has-error');
    input.removeAttribute('aria-invalid');
    const errorEl = field ? field.querySelector('.form__error') : null;
    if (errorEl) errorEl.textContent = '';
};

/** Телефон: 10–15 реальных цифр в допустимом формате. */
const isPhone = (value) => {
    const digits = value.replace(/\D/g, '');
    return /^[\d\s()+-]{10,18}$/.test(value) && digits.length >= 10 && digits.length <= 15;
};

/**
 * Валидация полей. Возвращает true, если ошибок нет.
 * @returns {boolean}
 */
const validateForm = () => {
    let firstInvalid = null;

    const name = form.elements.name;
    const contact = form.elements.contact;
    const consent = form.elements.consent;

    const mark = (input, ok, message) => {
        if (!ok) {
            showError(input, message);
            if (!firstInvalid) firstInvalid = input;
        } else {
            clearError(input);
        }
    };

    // Имя: от 2 символов
    mark(name, name.value.trim().length >= 2, 'Пожалуйста, укажите имя (минимум 2 буквы).');

    // Контакт: телефон (+7..., с реальными цифрами) или @никнейм в Telegram
    const value = contact.value.trim();
    const isTelegram = /^@[a-zA-Z0-9_]{3,32}$/.test(value);
    mark(contact, isPhone(value) || isTelegram,
        'Укажите телефон в формате +7 ... или ник в Telegram, начинающийся с @.');

    // Согласие на обработку ПД — обязательное
    mark(consent, consent.checked, 'Без согласия на обработку данных мы не сможем принять заявку.');

    // Фокус на первое проблемное поле — иначе пользователь не поймёт, что не так
    if (firstInvalid) firstInvalid.focus();

    return !firstInvalid;
};

/** Сбрасывает поля и все визуальные состояния ошибок. */
const resetForm = () => {
    form.reset();
    form.querySelectorAll('.form__field.has-error').forEach((el) => el.classList.remove('has-error'));
    form.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    form.querySelectorAll('.form__error').forEach((el) => { el.textContent = ''; });
};

// Очистка ошибки при исправлении поля
form.addEventListener('input', (e) => {
    if (e.target.matches('input, textarea')) clearError(e.target);
});

const setStatus = (text, type) => {
    statusEl.textContent = text;
    statusEl.className = `form__status is-${type}`;
};

form.addEventListener('submit', async (e) => {
    e.preventDefault(); // отправляем через fetch, без перезагрузки

    if (!validateForm()) return;

    const submitBtn = form.querySelector('.form__submit');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Отправляю…';

    // Тайм-аут 15 секунд: зависший SMTP не должен замораживать кнопку навсегда
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json' },
            signal: controller.signal,
        });

        // Обработчик может вернуть HTML-страницу (404 на статичном хостинге —
        // это «демо-режим»; HTML ошибки PHP на рабочем сервере — «ошибка сервера»)
        const contentType = response.headers.get('Content-Type') || '';
        if (!contentType.includes('application/json')) {
            if (response.status === 404) throw new Error('no-handler');
            throw new Error('server');
        }

        const result = await response.json();
        if (!response.ok || !result.ok) {
            // Показываем понятное сообщение от сервера, если оно есть
            throw new Error(result.message || 'server');
        }

        resetForm();
        setStatus('Спасибо! Заявка отправлена — я отвечу вам в течение дня.', 'success');
    } catch (err) {
        if (err.name === 'AbortError') {
            setStatus('Сервер не ответил за 15 секунд. Напишите мне в Telegram: @anna_vetrova_psih.', 'error');
        } else if (err.message === 'no-handler') {
            // Демо-режим: страница открыта без PHP (GitHub Pages и т.п.)
            setStatus('Демо-режим: обработчик формы не подключён. Напишите мне напрямую в Telegram — @anna_vetrova_psih.', 'error');
        } else if (err.message === 'server') {
            setStatus('Не получилось отправить. Попробуйте ещё раз или напишите в Telegram: @anna_vetrova_psih.', 'error');
        } else {
            // Понятное сообщение от серверной валидации
            setStatus(err.message, 'error');
        }
    } finally {
        clearTimeout(timer);
        submitBtn.disabled = false;
        submitBtn.textContent = 'Записаться на диагностику';
    }
});

/* ---------- 6. Прочее ---------- */
// Актуальный год в подвале
const yearEl = document.getElementById('year');
if (yearEl) yearEl.textContent = new Date().getFullYear();
