/* ==========================================================================
   Лендинг психолога — основной скрипт (ES6+, без зависимостей)
   Модули:
   1. Шапка: тень при скролле
   2. Мобильное меню (бургер)
   3. Появление блоков при скролле (IntersectionObserver)
   4. Форма заявки: валидация + отправка на php/send.php
   5. Прочее: текущий год в подвале
   ========================================================================== */
'use strict';

/* ---------- 1. Шапка: тень при скролле ---------- */
const header = document.getElementById('header');

const onScroll = () => {
    header.classList.toggle('is-scrolled', window.scrollY > 8);
};

onScroll();
window.addEventListener('scroll', onScroll, { passive: true });

/* ---------- 2. Мобильное меню ---------- */
const burger = document.getElementById('burger');
const nav = document.getElementById('nav');

const closeMenu = () => {
    nav.classList.remove('is-open');
    burger.setAttribute('aria-expanded', 'false');
    burger.setAttribute('aria-label', 'Открыть меню');
    document.body.style.overflow = '';
};

burger.addEventListener('click', () => {
    const isOpen = nav.classList.toggle('is-open');
    burger.setAttribute('aria-expanded', String(isOpen));
    burger.setAttribute('aria-label', isOpen ? 'Закрыть меню' : 'Открыть меню');
    // Блокируем прокрутку страницы под открытым меню
    document.body.style.overflow = isOpen ? 'hidden' : '';
});

// Клик по ссылке в меню закрывает его (важно на мобильных)
nav.addEventListener('click', (e) => {
    if (e.target.closest('a')) closeMenu();
});

// Esc закрывает меню
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeMenu();
});

/* ---------- 3. Появление блоков при скролле ---------- */
const revealItems = document.querySelectorAll('.reveal');

// Если браузер не поддерживает IO или пользователь отключил анимации — показываем всё сразу
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (!('IntersectionObserver' in window) || reducedMotion) {
    revealItems.forEach((el) => el.classList.add('is-visible'));
} else {
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target); // анимируем один раз
            }
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px' });

    revealItems.forEach((el) => observer.observe(el));
}

/* ---------- 4. Форма заявки ---------- */
const form = document.getElementById('lead-form');
const statusEl = document.getElementById('form-status');

/**
 * Показывает ошибку под полем и вешает класс has-error.
 * @param {HTMLInputElement|HTMLTextAreaElement} input
 * @param {string} message
 */
const showError = (input, message) => {
    const field = input.closest('.form__field');
    const errorEl = field.querySelector('.form__error');
    field.classList.add('has-error');
    if (errorEl) errorEl.textContent = message;
};

const clearError = (input) => {
    const field = input.closest('.form__field');
    field.classList.remove('has-error');
    const errorEl = field.querySelector('.form__error');
    if (errorEl) errorEl.textContent = '';
};

/**
 * Валидация полей. Возвращает true, если ошибок нет.
 * @returns {boolean}
 */
const validateForm = () => {
    let valid = true;

    const name = form.elements.name;
    const contact = form.elements.contact;
    const consent = form.elements.consent;

    // Имя: от 2 символов
    if (name.value.trim().length < 2) {
        showError(name, 'Пожалуйста, укажите имя (минимум 2 буквы).');
        valid = false;
    } else {
        clearError(name);
    }

    // Контакт: телефон (+7..., цифры, скобки, дефисы) или @никнейм в Telegram
    const value = contact.value.trim();
    const isPhone = /^\+?[\d\s()-]{10,18}$/.test(value);
    const isTelegram = /^@[a-zA-Z0-9_]{3,32}$/.test(value);
    if (!isPhone && !isTelegram) {
        showError(contact, 'Укажите телефон в формате +7 ... или ник в Telegram, начинающийся с @.');
        valid = false;
    } else {
        clearError(contact);
    }

    // Согласие на обработку ПД — обязательное
    if (!consent.checked) {
        showError(consent, 'Без согласия на обработку данных мы не сможем принять заявку.');
        valid = false;
    } else {
        clearError(consent);
    }

    return valid;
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

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json' },
        });

        // Обработчик может вернуть HTML-страницу ошибки (например, на статичном
        // хостинге, где нет PHP) — распознаём это по заголовку.
        const contentType = response.headers.get('Content-Type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error('no-handler');
        }

        const result = await response.json();
        if (!response.ok || !result.ok) {
            throw new Error(result.message || 'server');
        }

        form.reset();
        setStatus('Спасибо! Заявка отправлена — я отвечу вам в течение дня.', 'success');
    } catch (err) {
        if (err.message === 'no-handler') {
            // Демо-режим: страница открыта без PHP (GitHub Pages и т.п.)
            setStatus('Демо-режим: обработчик формы не подключён. Напишите мне напрямую в Telegram — @anna_vetrova_psih.', 'error');
        } else {
            setStatus('Не получилось отправить. Попробуйте ещё раз или напишите в Telegram: @anna_vetrova_psih.', 'error');
        }
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Записаться на диагностику';
    }
});

/* ---------- 5. Прочее ---------- */
// Актуальный год в подвале
const yearEl = document.getElementById('year');
if (yearEl) yearEl.textContent = new Date().getFullYear();
