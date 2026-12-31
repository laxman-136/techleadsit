const assert = require('node:assert/strict');
const {createHash, createHmac} = require('node:crypto');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = readFileSync(join(__dirname, '..', 'google-apps-script.js'), 'utf8');
const secret = 'offline-only-sql-sheet-secret-fixture';

function fixture(rows = []) {
    let locked = false;
    const sheet = {
        getLastRow: () => rows.length,
        getLastColumn: () => Math.max(0, ...rows.map(row => row.length)),
        getMaxColumns: () => 26,
        appendRow: row => rows.push(Array.from(row)),
        getRange(start, column, height = 1, width = 1) {
            return {
                getValues: () => Array.from({length: height}, (_, y) =>
                    Array.from({length: width}, (_, x) => rows[start - 1 + y]?.[column - 1 + x] ?? '')),
                setValues: values => values.forEach((row, y) =>
                    row.forEach((value, x) => { rows[start - 1 + y][column - 1 + x] = value; })),
                setValue: value => { rows[start - 1][column - 1] = value; },
                createTextFinder(text) {
                    return {
                        findNext() {
                            const cell = rows.slice(start - 1, start - 1 + height)
                                .map(row => row[column - 1])
                                .find(value => typeof value === 'string' && value.includes(text));
                            return cell ? {getValue: () => cell} : null;
                        }
                    };
                }
            };
        }
    };
    const context = {
        PropertiesService: {getScriptProperties: () => ({getProperty: key => key === 'TLIT_SQL_SHEETS_SECRET' ? secret : null})},
        Utilities: {
            Charset: {UTF_8: 'UTF-8'}, DigestAlgorithm: {SHA_256: 'SHA_256'},
            computeHmacSha256Signature: (value, key) => Array.from(createHmac('sha256', key).update(value).digest()),
            computeDigest: (algorithm, value) => Array.from(createHash('sha256').update(value).digest())
        },
        ContentService: {MimeType: {JSON: 'application/json'}, createTextOutput: text => ({setMimeType: () => JSON.parse(text)})},
        LockService: {getScriptLock: () => ({
            tryLock: () => { locked = true; return true; },
            hasLock: () => locked,
            releaseLock: () => { locked = false; }
        })},
        SpreadsheetApp: {getActiveSpreadsheet: () => ({getActiveSheet: () => sheet}), flush() {}}
    };
    vm.createContext(context);
    vm.runInContext(source, context);
    return {
        rows,
        post: body => context.doPost({postData: {contents: JSON.stringify(body)}})
    };
}

const data = {
    registration_id: '736a80b6-4d9e-4908-8a7e-0c515d8eee90',
    name: 'Offline Test', phone: '+919876543210', email: 'offline@example.test',
    status: 'Working Professional', experience: 'Absolute Beginner (Never coded)',
    goal: 'General upskilling', utm_campaign: '=fixture()'
};
function sign(row, issued = Math.floor(Date.now() / 1000)) {
    const payload = JSON.stringify(row);
    const signature = createHmac('sha256', secret).update(issued + '.' + payload).digest('hex');
    return {issued, payload, signature};
}

test('rejects unsigned, expired, and tampered submissions before touching the sheet', () => {
    const sheet = fixture();
    assert.equal(sheet.post(data).result, 'unauthorized');
    assert.equal(sheet.post(sign(data, Math.floor(Date.now() / 1000) - 301)).result, 'unauthorized');
    const modified = sign(data);
    modified.payload = JSON.stringify({...data, phone: '+919876543211'});
    assert.equal(sheet.post(modified).result, 'unauthorized');
    assert.equal(sheet.rows.length, 0);
});

test('saves a signed registration once and detects a changed payload with the same ID', () => {
    const sheet = fixture();
    assert.deepEqual(sheet.post(sign(data)), {result: 'success', registration_id: data.registration_id});
    assert.equal(sheet.rows.length, 2);
    assert.equal(sheet.rows[0][18], 'Verified Registration');
    assert.equal(sheet.rows[1][2], "'+919876543210");
    assert.equal(sheet.rows[1][9], "'=fixture()");
    assert.equal(sheet.post(sign(data)).result, 'success');
    assert.equal(sheet.rows.length, 2);
    assert.equal(sheet.post(sign({...data, name: 'Changed'})).result, 'conflict');
    assert.equal(sheet.rows.length, 2);
});

test('preserves an existing column when adding registration identifiers', () => {
    const headers = Array(19).fill('Legacy heading');
    headers[18] = 'Counsellor';
    const prior = Array(19).fill('Existing');
    const sheet = fixture([headers, prior]);
    assert.equal(sheet.post(sign(data)).result, 'success');
    assert.equal(sheet.rows[0][18], 'Counsellor');
    assert.equal(sheet.rows[1][18], 'Existing');
    assert.equal(sheet.rows[0][19], 'Verified Registration');
    assert.equal(sheet.rows[2].length, 20);
});
