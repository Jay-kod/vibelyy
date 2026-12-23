export const PASSWORD_STRENGTH_THRESHOLD = 80;

export function getPasswordRequirements(password) {
  const value = String(password || '');

  return [
    { id: 'length', label: 'At least 12 characters', met: value.length >= 12 },
    { id: 'lowercase', label: 'A lowercase letter', met: /[a-z]/.test(value) },
    { id: 'uppercase', label: 'An uppercase letter', met: /[A-Z]/.test(value) },
    { id: 'number', label: 'A number', met: /\d/.test(value) },
    { id: 'symbol', label: 'A symbol', met: /[^A-Za-z0-9]/.test(value) },
  ];
}

export function getPasswordStrength(password) {
  return getPasswordRequirements(password).filter((requirement) => requirement.met).length * 20;
}

export function isPasswordStrongEnough(password) {
  return getPasswordStrength(password) >= PASSWORD_STRENGTH_THRESHOLD;
}
