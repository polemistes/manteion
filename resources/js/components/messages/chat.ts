import type { PreparedImage } from '@/lib/image';
import type { MessageQuote, MessageSummary } from '@/types';

export type ChatMessage = MessageSummary & {
    /** Set while the server hasn't confirmed a message this tab sent. */
    pending?: 'sending' | 'failed';
    tempId?: string;
    /** The pictures a pending message is sending, kept for a retry. */
    pictureFiles?: File[];
};

/** What the composer hands over to send: words, pictures, or both. */
export type MessageDraft = {
    body: string;
    pictures: PreparedImage[];
};

/** As much of a message as its quote shows (MessageSummary::QUOTE_LENGTH). */
const QUOTE_LENGTH = 160;

/**
 * A message as the quote over an answer to it, made here for what the
 * server has not shaped yet: the strip over the composer, a message still
 * being sent, and a quote whose original was deleted while on screen.
 */
export function quoteOf(message: MessageSummary): MessageQuote {
    const text =
        message.body === null ? null : message.body.replace(/\s+/g, ' ').trim();
    const pictures = message.is_deleted ? [] : message.pictures;

    return {
        id: message.id,
        sender: { id: message.sender.id, name: message.sender.name },
        body:
            text !== null && text.length > QUOTE_LENGTH
                ? `${text.slice(0, QUOTE_LENGTH).trimEnd()}…`
                : text,
        picture_count: pictures.length,
        thumb_url: pictures[0]?.thumb_url ?? null,
        is_deleted: message.is_deleted,
    };
}

/** The box pictures are framed in inside a bubble, in CSS pixels. */
export const IMAGE_FRAME = 320;

export type BubblePosition = 'single' | 'first' | 'middle' | 'last';

/** The quick reactions offered beside a bubble and in the touch sheet. */
export const QUICK_REACTIONS = ['👍', '❤️', '😂', '😮', '😢'];

/** Tightened corners on the sender's side inside a group (full class names for Tailwind). */
export const BUBBLE_CORNERS: Record<
    'mine' | 'theirs',
    Record<BubblePosition, string>
> = {
    mine: {
        single: '',
        first: 'rounded-br-xs',
        middle: 'rounded-tr-xs rounded-br-xs',
        last: 'rounded-tr-xs',
    },
    theirs: {
        single: '',
        first: 'rounded-bl-xs',
        middle: 'rounded-tl-xs rounded-bl-xs',
        last: 'rounded-tl-xs',
    },
};
