// Release notes for the public changelog, newest first.
// Section types: 'added' (New Quests), 'changed' (Adjustments), 'fixed' (Slain Bugs).
export const changelog = [
    {
        version: '1.6.0',
        name: 'Thorncrest I',
        date: '2026-06-02',
        tagline: 'Dedicated login, multi-provider accounts, and a sharper profile.',
        sections: [
            {
                type: 'added',
                items: [
                    'Sign in with Apple alongside Google — link multiple providers to one account.',
                    'Dedicated login flow with a reworked password reset experience.',
                ],
            },
            {
                type: 'changed',
                items: [
                    'Avatar uploads are now compressed and resized automatically.',
                ],
            },
            {
                type: 'fixed',
                items: [
                    'Asset URLs now load correctly behind HTTPS reverse proxies.',
                ],
            },
        ],
    },
    {
        version: '1.5.0',
        name: 'Emberfall',
        date: '2026-04-18',
        tagline: 'Smarter reminders that learn from your daily rhythm.',
        sections: [
            {
                type: 'added',
                items: [
                    'Activity-based reminder learning — Questify suggests times when you actually act.',
                ],
            },
            {
                type: 'changed',
                items: [
                    'Level-up push notifications removed in favor of calmer in-app celebration.',
                ],
            },
        ],
    },
];
