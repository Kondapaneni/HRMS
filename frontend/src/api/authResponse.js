const SERVICE_MESSAGE = "Service temporarily unavailable. Please try again later.";

function isAuthEndpoint(url) {
    const path = String(url || '').split('?')[0].replace(/\/+$/, '');
    return /\/(?:login|me|auth\/otp\/(?:send|verify)|auth\/mfa\/verify|candidate\/(?:login|register|activate)|forgot-password|reset-password|change-password)$/.test(path);
}

function isObject(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }

function isNonemptyString(value) { return typeof value === 'string' && value.trim().length > 0; }

function isValidUser(user) {
    return isObject(user) &&
        (isNonemptyString(user.id) || (typeof user.id === 'number' && Number.isFinite(user.id))) &&
        isNonemptyString(user.email) &&
        ['admin', 'employee', 'candidate'].includes(user.role) &&
        [true, false, 1, 0, '1', '0', 't', 'f', 'true', 'false'].includes(user.forcePasswordChange);
}

function validateAuthResponse(url, data) {
    if (!isAuthEndpoint(url)) return data;
    const path = String(url).split('?')[0].replace(/\/+$/, '');
    if (!isObject(data) || data.error) throw new Error(SERVICE_MESSAGE);
    if (/\/(?:candidate\/login|login|auth\/otp\/verify|auth\/mfa\/verify)$/.test(path)) {
        if ((path.endsWith('/auth/otp/verify') || (path.endsWith('/login') && !path.endsWith('/candidate/login'))) && data.mfaRequired === true) {
            if (!isNonemptyString(data.mfaToken) || !isNonemptyString(data.email)) throw new Error(SERVICE_MESSAGE);
            return data;
        }
        if (data.sessionEstablished !== true || Object.hasOwn(data, 'token') || !isValidUser(data.user) ||
            (path.endsWith('/candidate/login') && data.user.role !== 'candidate')) throw new Error(SERVICE_MESSAGE);
        data.user.forcePasswordChange = [true, 1, '1', 't', 'true'].includes(data.user.forcePasswordChange);
    } else if (path.endsWith('/me')) {
        if (!isValidUser(data)) throw new Error(SERVICE_MESSAGE);
        data.forcePasswordChange = [true, 1, '1', 't', 'true'].includes(data.forcePasswordChange);
    } else if (!isNonemptyString(data.message)) {
        throw new Error(SERVICE_MESSAGE);
    }
    return data;
}

export { SERVICE_MESSAGE, isAuthEndpoint, validateAuthResponse };
