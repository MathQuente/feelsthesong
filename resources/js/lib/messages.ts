/** What a win says, by the attempt that got it. */
const WIN_MESSAGES = [
    'Acertou em cheio!',
    'Mandou muito bem!',
    'Muito bom!',
    'Boa!',
    'Foi por pouco!',
    'Ufa, na última!',
];

/** @param misses guesses and skips before the right one */
export const winMessage = (misses: number) => WIN_MESSAGES[misses];
