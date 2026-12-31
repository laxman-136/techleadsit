/* Appearance is local to this browser; campaign values still use WordPress settings. */
const settingsRoot = document.querySelector('.tl-settings');
function setSettingsTheme(theme) {
    settingsRoot.dataset.theme = theme;
    settingsRoot.querySelectorAll('[data-set-theme]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.setTheme === theme)));
    try { localStorage.setItem('tlit-settings-theme', theme); } catch (_) {}
}
let initialTheme = 'dark';
try { const saved = localStorage.getItem('tlit-settings-theme'); if (saved === 'light' || saved === 'dark') initialTheme = saved; } catch (_) {}
setSettingsTheme(initialTheme);
settingsRoot.querySelectorAll('[data-set-theme]').forEach(button => button.addEventListener('click', () => setSettingsTheme(button.dataset.setTheme)));

const settingsForm = document.getElementById('techleadsitForm');
let settingsDirty = false;
const saveButtons = settingsRoot.querySelectorAll('#techleadsitForm [type="submit"], [type="submit"][form="techleadsitForm"]');
const saveStatus = document.createElement('span');
saveStatus.className = 'tl-save-status';
saveStatus.setAttribute('role', 'status');
saveStatus.textContent = 'All changes saved';
const feedback = document.getElementById('tl-feedback');
if (settingsForm) {
    settingsForm.querySelector('.tl-save > span').prepend(saveStatus);
    settingsForm.addEventListener('input', formChanged);
    settingsForm.addEventListener('change', formChanged);
    settingsForm.addEventListener('submit', () => {
        settingsDirty = false;
        saveButtons.forEach(button => { button.disabled = true; });
        saveStatus.textContent = 'Saving changes…';
        feedback.textContent = 'Saving changes…';
    });
    window.addEventListener('pageshow', () => {
        saveButtons.forEach(button => { button.disabled = false; });
    });
    window.addEventListener('beforeunload', event => {
        if (settingsDirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
}
function formChanged(message) {
    settingsDirty = true;
    saveStatus.textContent = "Unsaved changes";
    feedback.textContent = typeof message === 'string' ? message : 'Unsaved changes. Save to update the connected landing pages.';
}
function restoreCampaignSettings() {
    settingsForm.reset();
    settingsForm.querySelectorAll('.otp-slug-checkbox').forEach(handleOtpSlugToggle);
    settingsDirty = false;
    saveStatus.textContent = "All changes saved";
    feedback.textContent = 'Saved values restored. No pending changes.';
}
