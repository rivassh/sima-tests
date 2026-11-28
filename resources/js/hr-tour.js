import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

const STORAGE_KEY = 'simaHrTourCompleted';
const TOUR_PARAM = 'tour';
const STEP_PARAM = 'step';
const TOUR_VALUE = 'hr';

function getStepFromUrl() {
    const params = new URLSearchParams(window.location.search);
    if (params.get(TOUR_PARAM) !== TOUR_VALUE) return null;
    const step = params.get(STEP_PARAM);
    return step ? parseInt(step, 10) : null;
}

function setTourUrl(url, step) {
    const u = new URL(url, window.location.origin);
    u.searchParams.set(TOUR_PARAM, TOUR_VALUE);
    u.searchParams.set(STEP_PARAM, step);
    return u.toString();
}

function isCompleted() {
    return localStorage.getItem(STORAGE_KEY) === '1';
}

function markCompleted() {
    localStorage.setItem(STORAGE_KEY, '1');
}

const steps = [
    {
        id: 1,
        element: '[data-tour="dashboard-personnel-link"]',
        popover: {
            title: 'گام ۱ — پرونده پرسنلی',
            description: 'برای شروع، روی لینک «مشاهده پرونده پرسنلی» بزنید تا به فهرست کارمندان بروید.',
            side: 'right',
            align: 'start',
        },
        onNextClick: () => {
            window.location.href = setTourUrl('/hr/users', 2);
        },
    },
    {
        id: 2,
        element: '[data-tour="users-table"]',
        popover: {
            title: 'گام ۲ — فهرست کارمندان',
            description: 'فهرست کارمندان را ببینید. برای مشاهده پرونده یک کارمند، روی دکمه «مشاهده پرونده» در سطر آن کارمند بزنید.',
            side: 'left',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => {
            window.location.href = setTourUrl('/hr/personnel-file/1', 3);
        },
    },
    {
        id: 3,
        element: '[data-tour="assignment-select"]',
        popover: {
            title: 'گام ۳ — توزیع فرم',
            description: 'فرم MP-HR-FRM-0037 را از لیست انتخاب کنید تا لینک تکمیل برای این کارمند ایجاد شود.',
            side: 'bottom',
            align: 'start',
        },
        waitForElement: 1500,
    },
    {
        id: 4,
        element: '[data-tour="send-link-btn"]',
        popover: {
            title: 'گام ۴ — ارسال لینک تکمیل',
            description: 'دکمه «ارسال لینک تکمیل» را بزنید تا لینک تکمیل فرم برای کارمند ارسال شود.',
            side: 'bottom',
            align: 'start',
        },
        waitForElement: 1500,
    },
    {
        id: 5,
        element: '[data-tour="file-content"]',
        popover: {
            title: 'گام ۵ — بررسی ارسال‌ها',
            description: 'پرونده پرسنلی کارمند و فایل‌های بارگذاری‌شده را بررسی کنید. پایان دوره راهنما.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => completeTour(),
    },
];

let driverInstance = null;
let tourFinished = false;

function completeTour() {
    tourFinished = true;
    markCompleted();
    if (driverInstance) {
        driverInstance.destroy();
        driverInstance = null;
    }
}

function startTour(fromStep = 1) {
    if (isCompleted()) return;
    if (!window.SIMA_IS_HR) return;

    const startIndex = Math.max(0, fromStep - 1);
    const tourSteps = steps.slice(startIndex);

    driverInstance = driver({
        showProgress: true,
        allowClose: true,
        overlayClickNext: false,
        keyboardControl: true,
        skipMissingElement: true,
        doneBtnText: 'بستن',
        nextBtnText: 'بعدی',
        prevBtnText: 'قبلی',
        closeBtnLabel: 'بستن',
        buttons: [
            { class: 'driver-btn-back', type: 'back', text: 'قبلی' },
            { class: 'driver-btn-next', type: 'next', text: 'بعدی' },
            { class: 'driver-btn-close', type: 'close', text: 'بستن' },
        ],
        onDestroyed() {
            driverInstance = null;
        },
    });

    driverInstance.setSteps(tourSteps);
    driverInstance.drive();
}

function startHrTour() {
    localStorage.removeItem(STORAGE_KEY);
    tourFinished = false;
    const u = new URL(window.location.href);
    u.searchParams.delete(TOUR_PARAM);
    u.searchParams.delete(STEP_PARAM);
    window.history.replaceState({}, '', u.toString());
    startTour(1);
}

document.addEventListener('DOMContentLoaded', () => {
    const step = getStepFromUrl();
    if (step && !isCompleted()) {
        startTour(step);
    } else if (!step && !isCompleted() && window.SIMA_IS_HR) {
        const path = window.location.pathname;
        if (path === '/hr/dashboard' || path === '/dashboard') {
            startTour(1);
        }
    }
});

window.startHrTour = startHrTour;

// Floating question-mark help button on every HR-eligible page
function ensureHrTourButton() {
    if (!window.SIMA_IS_HR) return;
    if (document.getElementById('simaHrTourHelpBtn')) return;
    const btn = document.createElement('button');
    btn.id = 'simaHrTourHelpBtn';
    btn.type = 'button';
    btn.title = 'راهنما HR';
    btn.setAttribute('aria-label', 'راهنما HR');
    btn.innerHTML = '<span style="display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:50%;border:2px solid #4f46e5;background:#fff;color:#4f46e5;font-weight:bold;font-size:20px;box-shadow:0 2px 8px rgba(0,0,0,.18);cursor:pointer;">?</span>';
    btn.style.position = 'fixed';
    btn.style.top = '1rem';
    btn.style.right = '1.5rem';
    btn.style.zIndex = '1000';
    btn.addEventListener('click', () => startHrTour());
    document.body.appendChild(btn);
}

document.addEventListener('DOMContentLoaded', ensureHrTourButton);
