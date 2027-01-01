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
 * The course page of a learner when the server is away, slow, broken, or has ended the session.
 *
 * @module     format_pathway/tests
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, send, server, settle, template, text, type} from './kit/moodle.mjs';

const node = (cmid, more = {}) => ({
    cmid, name: `Page ${cmid}`, state: 'todo', pos: 0, hasurl: true, url: `#${cmid}`, canflag: true, isflagged: false, ...more,
});

/** Opens the course page, with one weak spot, a study plan and the leaderboard. */
const open = async() => {
    page(template('format_pathway/local/content', {
        courseid: 2, isparticipant: true, hasreviews: true, hasunits: true, boardenabled: true, boardjoined: true,
        boardnickname: 'Ace',
        badgesearned: 0, badgestotal: 8, hasplan: true, plantarget: '2030-06-15', goaloptions: [{value: 30, selected: true}],
        reviewitems: [{cmid: 7, name: 'Page 7', isdue: true}],
        units: [{number: 1, sectionnum: 1, name: 'Unit', done: 0, total: 2, nodes: [node(7, {isflagged: true}), node(8)]}],
    }));
    window.matchMedia = () => ({matches: true});
    (await load('pathway')).init(2);
    await settle();
};

const NICKNAME = '#pathway-nick';
const BOARD = '[data-action="boardform"]';
const PLAN = '[data-action="saveplan"]';
const ALL = {submit_review: {xp: 5, mastered: false}, toggle_review: {}, save_plan: {saved: true}, set_leaderboard: {joined: true}};

const answers = (list = ALL) => server.answers(Object.fromEntries(
    Object.entries(list).map(([name, answer]) => [`format_pathway_${name}`, answer])
));
const notice = () => document.querySelector('[data-region="pathway-error"]')?.textContent ?? '';
const locked = (place) => [...document.querySelectorAll(`${place} button`)].map((button) => button.disabled);

/** Everything a learner can change on the page: what is pressed, the web service, its arguments and the confirmation. */
const actions = [
    ['.pathway-review-item [data-remembered="1"]', 'submit_review', {courseid: 2, cmid: 7, remembered: true}, 'reviewsaved'],
    ['.pathway-review-item [data-remembered="0"]', 'submit_review', {courseid: 2, cmid: 7, remembered: false}, 'reviewsaved'],
    ['[data-action="flag"][data-cmid="8"]', 'toggle_review', {courseid: 2, cmid: 8, flag: true}, 'flagadded'],
    ['[data-action="flag"][data-cmid="7"]', 'toggle_review', {courseid: 2, cmid: 7, flag: false}, 'flagremoved'],
    ['[data-action="clearplan"]', 'save_plan', {courseid: 2, targetdate: 0, dailygoal: 30}, 'plansaved'],
    ['[data-action="leaveboard"]', 'set_leaderboard', {courseid: 2, joined: false, nickname: ''}, 'boardsaved'],
];

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

for (const [selector, name, args, key] of actions) {
    test(`${selector}: a double click is one request`, async() => {
        await open();
        answers();
        const button = document.querySelector(selector);
        button.click();
        button.click();
        await settle();
        button.click();
        await settle();
        assert.deepEqual(server.requests.map((one) => [one.name, one.args]), [[`format_pathway_${name}`, args]]);
        assert.deepEqual(seen.toasts.map((toast) => toast.message ?? toast), [text(key, undefined, 5)]);
    });
}

test('forms sent twice are one request, with the text and the day as they were typed', async() => {
    await open();
    answers();
    type(document.querySelector(NICKNAME), ' n<30 & "co" ');
    for (const form of [BOARD, BOARD, PLAN, PLAN]) {
        send(document.querySelector(form), 'submit');
    }
    await settle();
    assert.equal(server.requests.length, 2);
    assert.equal(server.named('set_leaderboard')[0].args.nickname, 'n<30 & "co"');
    const day = new Date(server.named('save_plan')[0].args.targetdate * 1000);
    assert.deepEqual([day.getFullYear(), day.getMonth(), day.getDate()], [2030, 5, 15]);
});

for (const [state, key] of [
    ['refused', 'errorconnection'], ['down', 'errorconnection'], ['garbage', 'errorconnection'], ['loggedout', 'errorsession'],
]) {
    test(`server ${state}: the page, the nickname and the date stay, and the button works again`, async() => {
        await open();
        type(document.querySelector(NICKNAME), 'Pathfinder');
        document.querySelector('#pathway-target').value = '2031-01-02';
        server.state = state;
        for (const form of [BOARD, PLAN]) {
            send(document.querySelector(form), 'submit');
            await settle();
            assert.equal(notice(), text(key));
            assert.ok(document.querySelector(`${form} [role="alert"]`));
            assert.ok(!locked(form).includes(true));
        }
        assert.equal(document.querySelectorAll('[data-region="pathway-error"]').length, 1);
        assert.equal(document.querySelector(NICKNAME).value, 'Pathfinder');
        assert.equal(document.querySelector('#pathway-target').value, '2031-01-02');
        assert.deepEqual([seen.signin, seen.exceptions, seen.pending], [[], [], []]);

        server.state = 'ok';
        answers();
        send(document.querySelector(BOARD), 'submit');
        await settle();
        assert.equal(notice(), '');
        assert.equal(server.requests.at(-1).args.nickname, 'Pathfinder');
    });
}

test('a server that never answers is given up after half a minute', async() => {
    await open();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    send(document.querySelector(BOARD), 'submit');
    await settle();
    mock.timers.tick(29000);
    await settle();
    assert.deepEqual([notice(), locked(BOARD)], ['', [true, true]]);
    mock.timers.tick(1000);
    await settle();
    assert.deepEqual([notice(), locked(BOARD)], [text('errorconnection'), [false, false]]);
});

test('a refusal of Moodle is shown in its own words', async() => {
    await open();
    answers({save_plan: refusal('plantoofar', text('plantoofar'))});
    send(document.querySelector(PLAN), 'submit');
    await settle();
    assert.equal(notice(), text('plantoofar'));
    assert.deepEqual(seen.exceptions, []);
});

test('after a login in another tab both changes go through with the new key', async() => {
    await open();
    const config = globalThis.stubsOfMoodle('core/config');
    const answer = () => {
        if (config.sesskey === 'key') {
            throw refusal('invalidsesskey');
        }
        return {};
    };
    answers({save_plan: answer, set_leaderboard: answer});
    server.answers({'page.php': '<script>M.cfg = {"sesskey":"fresh","userId":3}</script>'});
    send(document.querySelector(BOARD), 'submit');
    send(document.querySelector(PLAN), 'submit');
    await settle();
    assert.deepEqual([server.named('save_plan').length, server.named('set_leaderboard').length, notice()], [2, 2, '']);
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    await open();
    answers({set_leaderboard: refusal('invalidsesskey')});
    server.answers({'page.php': '<script>M.cfg = {"sesskey":"fresh","userId":44}</script>'});
    send(document.querySelector(BOARD), 'submit');
    await settle();
    assert.deepEqual([server.named('set_leaderboard').length, notice()], [1, text('errorsession')]);
});
