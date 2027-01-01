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
 * Requests to the server that keep what a learner has typed.
 *
 * The module core/ajax opens the page for the login when the session has ended, and waits for ever for a server that does not
 * answer. Here the request fails instead, and the page stays as it is.
 *
 * @module     format_pathway/request
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Pending from 'core/pending';

// Milliseconds until a server that does not answer counts as out of reach.
const TIMEOUT = 30000;

// Codes of Moodle for a session that has ended or was replaced by another one.
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/**
 * Fetches an address, but does not wait for ever, neither for the answer nor for its end.
 *
 * @param {String} url Address.
 * @param {Object} options Options of the request.
 * @param {Function} read Reads the answer.
 * @returns {Promise}
 */
const load = async(url, options, read) => {
    const control = new AbortController();
    const timer = window.setTimeout(() => control.abort(), TIMEOUT);
    try {
        return await read(await window.fetch(url, {credentials: 'same-origin', signal: control.signal, ...options}));
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Takes over the key of a new session after a login in another tab. It counts only when the same person has logged in: at a
 * shared computer, nothing may be sent in the name of the next person.
 *
 * @param {String} used Key of the call that has failed.
 * @returns {Promise<Boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another call has failed at the same time and was quicker.
        return true;
    }
    try {
        const page = await load(window.location.href, {}, (response) => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch (error) {
        return false;
    }
};

/**
 * Sends one call.
 *
 * @param {String} methodname Name of the web service.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const send = async(methodname, args) => {
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
    const answer = await load(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, (response) => response.json());
    const result = Array.isArray(answer) ? answer[0] : answer;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(new Error(problem.message ?? problem.error), problem);
    }
    if (!result || !('data' in result)) {
        throw new Error('The answer is no result of a web service.');
    }
    return result.data;
};

/**
 * Calls a web service. After a login in another tab, it is sent once more with the new key.
 *
 * @param {String} methodname Name.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
export const request = async(methodname, args) => {
    const pending = new Pending(`format_pathway/request:${methodname}`);
    const used = Config.sesskey;
    try {
        return await send(methodname, args);
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        if (!await renewKey(used)) {
            throw Object.assign(new Error(error.message), {errorcode: 'errorsession'});
        }
        return await send(methodname, args);
    } finally {
        pending.resolve();
    }
};
