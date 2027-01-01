// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Interactions for the Pathway course format: spaced reviews and the study plan.
 *
 * @module     format_pathway/pathway
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Log from 'core/log';
import Notification from 'core/notification';
import {add as addToast} from 'core/toast';
import {getString, getStrings} from 'core/str';
import CourseEvents from 'core_course/events';
import {request} from 'format_pathway/request';

const SELECTORS = {
    ROOT: '[data-region="pathway"]',
    REVIEW: '[data-action="review"]',
    PLAN_FORM: '[data-action="saveplan"]',
    CLEAR_PLAN: '[data-action="clearplan"]',
    FLAG: '[data-action="flag"]',
    BOARD_FORM: '[data-action="boardform"]',
    LEAVE_BOARD: '[data-action="leaveboard"]',
    CURRENT: '.pathway-node.is-current',
};

/** Milliseconds to let a toast show before the page refreshes its numbers. */
const REFRESH_DELAY = 1200;

// Read when the page opens, because without a network there is no way to get them later.
const texts = {};

/**
 * Loads the messages for failed requests.
 */
const loadTexts = async() => {
    const keys = ['errorconnection', 'errorsession'];
    const strings = await getStrings(keys.map((key) => ({key, component: 'format_pathway'})));
    keys.forEach((key, index) => {
        texts[key] = strings[index];
    });
};

/**
 * Says why a request has failed, below the button and without the server. Moodle has words of its own for what it refuses.
 *
 * @param {HTMLElement} place Form or entry with the button.
 * @param {Error} error Error.
 */
const fail = (place, error) => {
    const text = texts[error.errorcode ?? 'errorconnection'] ?? (error.errorcode ? error.message : '');
    Log.error(error);
    if (!text) {
        Notification.exception(error);
        return;
    }
    const box = document.createElement('p');
    box.className = 'alert alert-danger w-100 mt-2 mb-0';
    box.dataset.region = 'pathway-error';
    box.setAttribute('role', 'alert');
    box.textContent = text;
    place.append(box);
};

/**
 * Sends one change, and reloads the page afterwards so that XP, streak and queue are right. The buttons at this place are
 * locked until the page is new, so a double click sends one request.
 *
 * @param {HTMLElement} place Form or entry with the button.
 * @param {String} name Web service without the prefix.
 * @param {Object} args Arguments.
 * @param {Function} message Gives key and value of the text that confirms it, from the result.
 */
const change = async(place, name, args, message) => {
    const buttons = [...place.querySelectorAll('button')];
    if (buttons.some((button) => button.disabled)) {
        return;
    }
    document.querySelectorAll('[data-region="pathway-error"]').forEach((box) => box.remove());
    buttons.forEach((button) => {
        button.disabled = true;
    });
    try {
        const result = await request(`format_pathway_${name}`, args);
        setTimeout(() => window.location.reload(), REFRESH_DELAY);
        const [key, value] = message(result);
        // The change is stored. A confirmation that cannot be shown is no reason to send it again.
        getString(key, 'format_pathway', value).then((text) => addToast(text, {type: 'success'})).catch(Log.error);
    } catch (error) {
        buttons.forEach((button) => {
            button.disabled = false;
        });
        fail(place, error);
    }
};

/**
 * Initialises the pathway page.
 *
 * @param {Number} courseId Course id.
 */
export const init = (courseId) => {
    const root = document.querySelector(SELECTORS.ROOT);
    if (!root) {
        return;
    }

    loadTexts().catch(Log.error);

    root.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        const cmid = parseInt(button?.closest('[data-cmid]')?.dataset.cmid, 10);
        if (button?.matches(SELECTORS.REVIEW)) {
            const args = {courseid: courseId, cmid, remembered: button.dataset.remembered === '1'};
            const message = ({mastered, xp}) => [mastered ? 'reviewmastered' : 'reviewsaved', xp];
            change(button.closest('li'), 'submit_review', args, message);
        } else if (button?.matches(SELECTORS.FLAG)) {
            const flag = button.dataset.flag === '1';
            const args = {courseid: courseId, cmid, flag};
            change(button.parentElement, 'toggle_review', args, () => [flag ? 'flagadded' : 'flagremoved']);
        } else if (button?.matches(SELECTORS.CLEAR_PLAN)) {
            change(button.form, 'save_plan', {courseid: courseId, targetdate: 0, dailygoal: 30}, () => ['plansaved']);
        } else if (button?.matches(SELECTORS.LEAVE_BOARD)) {
            change(button.form, 'set_leaderboard', {courseid: courseId, joined: false, nickname: ''}, () => ['boardsaved']);
        }
    });

    root.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.matches(SELECTORS.BOARD_FORM)) {
            event.preventDefault();
            const nickname = form.querySelector('input[type="text"]').value.trim();
            change(form, 'set_leaderboard', {courseid: courseId, joined: true, nickname}, () => ['boardsaved']);
        } else if (form.matches(SELECTORS.PLAN_FORM)) {
            event.preventDefault();
            // Noon avoids timezone edge cases around midnight.
            const noon = new Date(`${form.querySelector('input[type="date"]').value}T12:00:00`);
            const args = {
                courseid: courseId,
                targetdate: Math.floor(noon.getTime() / 1000),
                dailygoal: parseInt(form.querySelector('select').value, 10),
            };
            change(form, 'save_plan', args, () => ['plansaved']);
        }
    });

    // The button of Moodle changes only itself; the path, XP and achievements need a new page.
    root.addEventListener(CourseEvents.manualCompletionToggled, () => window.location.reload());

    const current = root.querySelector(SELECTORS.CURRENT);
    if (current && !window.location.hash) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        current.scrollIntoView({block: 'center', behavior: reduce ? 'auto' : 'smooth'});
    }
};
