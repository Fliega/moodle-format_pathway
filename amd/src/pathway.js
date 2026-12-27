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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {add as addToast} from 'core/toast';
import {get_string as getString} from 'core/str';
import CourseEvents from 'core_course/events';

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

/**
 * Calls a web service.
 *
 * @param {String} methodname Web service name.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Ajax.call([{methodname, args}])[0];

/**
 * Shows a toast and then reloads so XP, streak and queue are recalculated.
 *
 * @param {String} message Message to show.
 */
const confirmAndRefresh = async(message) => {
    await addToast(message, {type: 'success'});
    setTimeout(() => window.location.reload(), REFRESH_DELAY);
};

/**
 * Handles a click on "Got it" or "Still shaky".
 *
 * @param {Number} courseId Course id.
 * @param {HTMLElement} button The clicked button.
 */
const handleReview = async(courseId, button) => {
    const item = button.closest('[data-cmid]');
    const buttons = item.querySelectorAll(SELECTORS.REVIEW);
    buttons.forEach((element) => {
        element.disabled = true;
    });
    try {
        const result = await call('format_pathway_submit_review', {
            courseid: courseId,
            cmid: parseInt(item.dataset.cmid, 10),
            remembered: button.dataset.remembered === '1',
        });
        const key = result.mastered ? 'reviewmastered' : 'reviewsaved';
        await confirmAndRefresh(await getString(key, 'format_pathway', result.xp));
    } catch (error) {
        buttons.forEach((element) => {
            element.disabled = false;
        });
        Notification.exception(error);
    }
};

/**
 * Saves or removes the study plan.
 *
 * @param {Number} courseId Course id.
 * @param {Number} targetDate Target timestamp, 0 to remove.
 * @param {Number} dailyGoal Daily XP goal.
 */
const savePlan = async(courseId, targetDate, dailyGoal) => {
    try {
        await call('format_pathway_save_plan', {courseid: courseId, targetdate: targetDate, dailygoal: dailyGoal});
        await confirmAndRefresh(await getString('plansaved', 'format_pathway'));
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Marks an activity for review, or removes the mark.
 *
 * @param {Number} courseId Course id.
 * @param {HTMLElement} button The clicked button.
 */
const handleFlag = async(courseId, button) => {
    const flag = button.dataset.flag === '1';
    button.disabled = true;
    try {
        await call('format_pathway_toggle_review', {
            courseid: courseId,
            cmid: parseInt(button.dataset.cmid, 10),
            flag,
        });
        await confirmAndRefresh(await getString(flag ? 'flagadded' : 'flagremoved', 'format_pathway'));
    } catch (error) {
        button.disabled = false;
        Notification.exception(error);
    }
};

/**
 * Joins, updates or leaves the leaderboard.
 *
 * @param {Number} courseId Course id.
 * @param {Boolean} joined Whether the learner takes part.
 * @param {String} nickname Optional nickname.
 */
const saveBoard = async(courseId, joined, nickname) => {
    try {
        await call('format_pathway_set_leaderboard', {courseid: courseId, joined, nickname});
        await confirmAndRefresh(await getString('boardsaved', 'format_pathway'));
    } catch (error) {
        Notification.exception(error);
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

    root.addEventListener('click', (event) => {
        const reviewButton = event.target.closest(SELECTORS.REVIEW);
        if (reviewButton) {
            handleReview(courseId, reviewButton);
            return;
        }
        const flagButton = event.target.closest(SELECTORS.FLAG);
        if (flagButton) {
            handleFlag(courseId, flagButton);
            return;
        }
        if (event.target.closest(SELECTORS.CLEAR_PLAN)) {
            savePlan(courseId, 0, 30);
            return;
        }
        if (event.target.closest(SELECTORS.LEAVE_BOARD)) {
            saveBoard(courseId, false, '');
        }
    });

    root.addEventListener('submit', (event) => {
        const boardForm = event.target.closest(SELECTORS.BOARD_FORM);
        if (boardForm) {
            event.preventDefault();
            saveBoard(courseId, true, boardForm.querySelector('input[type="text"]').value.trim());
            return;
        }
        const form = event.target.closest(SELECTORS.PLAN_FORM);
        if (!form) {
            return;
        }
        event.preventDefault();
        const date = form.querySelector('input[type="date"]').value;
        const goal = parseInt(form.querySelector('select').value, 10);
        // Noon avoids timezone edge cases around midnight.
        const timestamp = Math.floor(new Date(`${date}T12:00:00`).getTime() / 1000);
        savePlan(courseId, timestamp, goal);
    });

    // The button of Moodle changes only itself; the path, XP and achievements need a new page.
    root.addEventListener(CourseEvents.manualCompletionToggled, () => window.location.reload());

    const current = root.querySelector(SELECTORS.CURRENT);
    if (current && !window.location.hash) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        current.scrollIntoView({block: 'center', behavior: reduce ? 'auto' : 'smooth'});
    }
};
