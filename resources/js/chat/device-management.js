import nacl from 'tweetnacl';
import { verifyAccountKeyPossession } from './device-keys.js';

const root = document.querySelector('[data-messenger-devices]');
if (root) {
    const userId = Number(root.dataset.userId);
    const csrfToken = root.dataset.csrf;
    const currentDeviceId = localStorage.getItem(`messengerDeviceId_${userId}`);
    const status = root.querySelector('[data-device-status]');

    root.querySelectorAll('[data-revoke-device]').forEach(button => {
        const deviceId = Number(button.dataset.revokeDevice);
        const deviceUuid = button.dataset.deviceUuid;
        const isCurrent = deviceUuid === currentDeviceId;

        if (isCurrent) {
            button.textContent = 'Отозвать это устройство';
            button.classList.add('is-current-device');
        }

        button.addEventListener('click', async () => {
            const deviceName = button.dataset.deviceName || 'устройство';
            const warning = isCurrent
                ? `Отозвать текущее устройство «${deviceName}»? После этого страница потеряет доступ к новым ключам. Продолжить?`
                : `Отозвать «${deviceName}»? Сервер удалит выданные этому устройству конверты ключей. Уже полученные им ключи отозвать невозможно.`;
            if (!window.confirm(warning)) return;

            button.disabled = true;
            if (status) status.textContent = 'Подтверждаем владение ключом аккаунта…';

            try {
                await verifyAccountKeyPossession({ userId, csrfToken }, nacl);
                const response = await fetch(`/messenger/devices/${deviceId}`, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || `Ошибка отзыва устройства: ${response.status}`);

                if (isCurrent) {
                    localStorage.removeItem(`messengerDeviceId_${userId}`);
                }
                if (status) status.textContent = data.message || 'Устройство отозвано.';
                window.location.reload();
            } catch (error) {
                if (status) status.textContent = error.message || 'Не удалось отозвать устройство.';
                button.disabled = false;
            }
        });
    });
}
