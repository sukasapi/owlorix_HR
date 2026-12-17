import type { Person } from '@/types';

export interface Readers {
    read: (Person & { read_at: string })[];
    unread: Person[];
}

export interface Announcement {
    id: number;
    title: string;
    body: string;
    important: boolean;
    /** Sent back with "Sudah saya baca", so a mark never counts for a text the person did not see */
    revision: number;
    /** null when the author's account is gone */
    by: string | null;
    published_at: string;
    edited_at: string | null;
    /** Last studio date it is current (Y-m-d) */
    expires_on: string | null;
    /** Important, and this person has not marked it yet */
    waiting: boolean;
    read_at: string | null;
    /** Only for who writes announcements, and only on important ones */
    readers?: Readers | null;
}

export interface StudioAnnouncements {
    waiting: Announcement | null;
    waiting_count: number;
    latest: Pick<Announcement, 'id' | 'title' | 'important' | 'published_at'>[];
}

export interface PastPage {
    data: Announcement[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
