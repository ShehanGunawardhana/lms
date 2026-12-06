function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

window.portalPush = {
    isSupported() {
        return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    },

    getPermission() {
        return 'Notification' in window ? Notification.permission : 'denied';
    },

    async getCurrentSubscription() {
        if (!this.isSupported()) {
            return null;
        }
        const registration = await navigator.serviceWorker.ready;
        return registration.pushManager.getSubscription();
    },

    async subscribe(subscribeUrl, csrfToken, vapidPublicKey = '') {
        if (!this.isSupported()) {
            throw new Error('Web Push is not supported in this browser.');
        }

        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            throw new Error('Browser notification permission was denied.');
        }

        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();

        if (!subscription) {
            const options = { userVisibleOnly: true };
            if (vapidPublicKey) {
                options.applicationServerKey = urlBase64ToUint8Array(vapidPublicKey);
            }
            subscription = await registration.pushManager.subscribe(options);
        }

        const payload = subscription.toJSON();
        const res = await fetch(subscribeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        });

        if (!res.ok) {
            throw new Error('Unable to register push subscription with server.');
        }

        return subscription;
    },

    async unsubscribe(unsubscribeUrl, csrfToken) {
        const subscription = await this.getCurrentSubscription();
        if (!subscription) {
            return false;
        }

        const endpoint = subscription.endpoint;
        await fetch(unsubscribeUrl, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ endpoint }),
        });

        await subscription.unsubscribe();
        return true;
    },
};
