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
 * Shared toast-based error reporting for MooTube Basic AMD modules.
 *
 * @module     format_mtubebs/error_toast
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {escapeHtml} from 'format_mtubebs/escape';

/** @type {string} Webservice error code that should use a warning toast. */
const WARNING_ERROR_CODE = 'invalidparameter';

/**
 * The message a jQuery AJAX transport failure carries (e.g. POST too large), which rejects with a jqXHR,
 * not a Moodle exception.
 *
 * @param {Object} error The jqXHR-like rejection, with a numeric status.
 * @returns {Promise<string|null>} The message to show, or null when the failure names none.
 */
const transportMessage = async(error) => {
    const responseText = (error.responseText || '').trim();
    if (responseText) {
        try {
            const parsed = JSON.parse(responseText);
            const first = Array.isArray(parsed) ? parsed[0] : parsed;
            if (first?.exception?.message) {
                return escapeHtml(first.exception.message);
            }
        } catch {
            // Not JSON — fall through.
        }
    }
    if (error.status === 413) {
        return getString('courseimageuploaderror', 'format_mtubebs');
    }
    return null;
};

/**
 * Show the first string found for an error code, trying each language component in turn.
 *
 * @param {string} errorcode The string identifier.
 * @param {Array} components The components to try, in order; empty entries are skipped.
 * @returns {Promise<boolean>} Whether a toast was shown.
 */
const toastFromString = async(errorcode, components) => {
    for (const langcomponent of components) {
        if (!langcomponent) {
            continue;
        }
        try {
            await addToast(await getString(errorcode, langcomponent), {type: 'danger'});
            return true;
        } catch {
            // Try the next language component.
        }
    }
    return false;
};

/**
 * Show a toast for AJAX and runtime errors instead of the debug exception modal.
 *
 * Toasts render HTML, so server and transport messages are escaped here; a string argument must be a language
 * string, with any value interpolated into it escaped by the caller.
 *
 * @param {Object|Error|string} error Rejection object, Error, or message string.
 * @returns {Promise<void>}
 */
export const notifyError = async(error) => {
    if (typeof error === 'string') {
        await addToast(error, {type: 'danger'});
        return;
    }

    if (error?.errorcode === 'servicerequireslogin') {
        return;
    }

    if (error && typeof error === 'object' && typeof error.status === 'number') {
        const transport = await transportMessage(error);
        if (transport) {
            await addToast(transport, {type: 'danger'});
            return;
        }
    }

    const message = (error?.message || '').trim();
    if (message) {
        const unresolved = message.match(/^([a-z]\w*)\/(\w+)$/i);
        if (unresolved && await toastFromString(unresolved[2], [unresolved[1], 'error', 'core'])) {
            return;
        }

        const type = error?.errorcode === WARNING_ERROR_CODE ? 'warning' : 'danger';
        await addToast(escapeHtml(message), {type});
        return;
    }

    if (error?.errorcode && await toastFromString(error.errorcode, ['error', error?.module, 'core'])) {
        return;
    }

    await addToast(await getString('error'), {type: 'danger'});
};
