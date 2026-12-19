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

const driverOptions = {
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
};

// Dashboard tour steps
const dashboardSteps = [
    {
        id: 1,
        element: '[data-tour="dashboard-personnel-link"]',
        popover: {
            title: 'گام ۱ — داشبورد',
            description: 'داشبورد شما آمار و اطلاعات شخصی را نمایش می‌دهد. برای شروع، روی «مشاهده پرونده پرسنلی» بزنید.',
            side: 'right',
            align: 'start',
        },
        onNextClick: () => {
            window.location.href = setTourUrl('/hr/dashboard', 2);
        },
    },
    {
        id: 2,
        element: '#myPersonnelFile',
        popover: {
            title: 'گام ۲ — پرونده پرسنلی',
            description: 'اینجا وضعیت فایل‌ها و دستاوردهای پرسنلی شما نمایش داده می‌شود.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => {
            window.location.href = setTourUrl('/hr/dashboard', 3);
        },
    },
    {
        id: 3,
        element: '#myPm4Requests',
        popover: {
            title: 'گام ۳ — درخواست‌های شما',
            description: 'درخواست‌های فرآیندی در حال پردازش در این بخش لیست می‌شوند.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => {
            window.location.href = setTourUrl('/hr/dashboard', 4);
        },
    },
    {
        id: 4,
        element: '#conversationsList',
        popover: {
            title: 'گام ۴ — گفتگوها',
            description: 'سابقه گفتگوها با دستیار هوش مصنوعی در این بخش قابل مشاهده است.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => completeTour(),
    },
];

// Chat tour steps
const chatSteps = [
    {
        id: 1,
        element: '#phone-input, input[placeholder*="09"]',
        popover: {
            title: 'گام ۱ — ورود به چت',
            description: 'برای شروع استفاده از چت، ابتدا شماره موبایل خود را وارد کنید.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
    },
    {
        id: 2,
        element: '#input, textarea[placeholder*="پیام"], textarea[placeholder*="message"], [contenteditable="true"]',
        popover: {
            title: 'گام ۲ — ارسال پیام',
            description: 'متن پیام خود را در اینجا بنویسید و دکمه ارسال را بزنید.',
            side: 'top',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => completeTour(),
    },
];

// Profile tour steps
const profileSteps = [
    {
        id: 1,
        element: '[data-tour="profile-edit"], a[href*="profile"], [href="/profile"]',
        popover: {
            title: 'گام ۱ — پروفایل',
            description: 'به پروفایل شخصی خود مراجعه کنید تا اطلاعات خود را مشاهده و ویرایش کنید.',
            side: 'right',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => completeTour(),
    },
];

// Landing tour steps
const landingSteps = [
    {
        id: 1,
        element: '.nav-login, a[href="/chat"], [href="/chat"]',
        popover: {
            title: 'گام ۱ — شروع',
            description: 'برای دسترسی به داشبورد و چت، روی دکمه «ورود» در ناوبر کلیک کنید.',
            side: 'bottom',
            align: 'start',
        },
        waitForElement: 1500,
        onNextClick: () => completeTour(),
    },
];

const sectionTours = {
    '/hr/dashboard': dashboardSteps,
    '/dashboard': dashboardSteps,
    '/chat': chatSteps,
    '/profile': profileSteps,
    '/': landingSteps,
};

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

function startTour(steps, fromStep = 1) {
    if (isCompleted()) return;

    const startIndex = Math.max(0, fromStep - 1);
    const tourSteps = steps.slice(startIndex);

    driverInstance = driver({
        ...driverOptions,
    });

    driverInstance.setSteps(tourSteps);
    driverInstance.drive();
}

function getStepsForPath(path) {
    for (const [key, steps] of Object.entries(sectionTours)) {
        if (path === key || path.startsWith(key + '/')) {
            return steps;
        }
    }
    return null;
}

function startHrTour() {
    localStorage.removeItem(STORAGE_KEY);
    tourFinished = false;
    const u = new URL(window.location.href);
    u.searchParams.delete(TOUR_PARAM);
    u.searchParams.delete(STEP_PARAM);
    window.history.replaceState({}, '', u.toString());
    const steps = getStepsForPath(window.location.pathname);
    if (steps) {
        startTour(steps, 1);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const step = getStepFromUrl();
    if (step && !isCompleted()) {
        const steps = getStepsForPath(window.location.pathname);
        if (steps) {
            startTour(steps, step);
        }
    } else if (!step && !isCompleted()) {
        const steps = getStepsForPath(window.location.pathname);
        if (steps) {
            startTour(steps, 1);
        }
    }
});

window.startHrTour = startHrTour;

// Floating question-mark help button on every page
function ensureHrTourButton() {
    if (document.getElementById('simaHrTourHelpBtn')) return;
    const btn = document.createElement('button');
    btn.id = 'simaHrTourHelpBtn';
    btn.type = 'button';
    btn.title = 'راهنما';
    btn.setAttribute('aria-label', 'راهنما');
    btn.innerHTML = '<span style="display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:50%;border:2px solid #4f46e5;background:#fff;color:#4f46e5;font-weight:bold;font-size:20px;box-shadow:0 2px 8px rgba(0,0,0,.18);cursor:pointer;">?</span>';
    btn.style.position = 'fixed';
    btn.style.top = '50%';
    btn.style.right = '1.5rem';
    btn.style.transform = 'translateY(-50%)';
    btn.style.zIndex = '1000';
    btn.addEventListener('click', () => startHrTour());
    document.body.appendChild(btn);
}

document.addEventListener('DOMContentLoaded', ensureHrTourButton);
