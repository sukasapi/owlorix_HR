import { type ReactNode, type Ref, useId } from 'react';

interface CardProps {
    title: ReactNode;
    /** A number after the title, such as how many rows the card holds */
    count?: number;
    /** Right side of the head: a date range, a filter, a link, or the card's one button */
    aside?: ReactNode;
    /** `need`: something in the card waits for the viewer, so the head turns gold */
    tone?: 'plain' | 'need';
    /** For a heading that takes focus after an action removed the button that had it */
    titleId?: string;
    titleRef?: Ref<HTMLHeadingElement>;
    titleFocusable?: boolean;
    className?: string;
    children: ReactNode;
}

/**
 * One section of a page (docs/desainUI_v3): a head with the title, then the body. Put `CardBody`, `CardBand`, and
 * `card-rows` lists inside; never another card.
 */
export function Card({ title, count, aside, tone = 'plain', titleId, titleRef, titleFocusable = false, className = '', children }: CardProps) {
    const autoId = useId();
    const id = titleId ?? autoId;

    return (
        <section className={`card ${tone === 'need' ? 'card-need' : ''} ${className}`} aria-labelledby={id}>
            <div className="card-head">
                <h2 id={id} ref={titleRef} tabIndex={titleFocusable ? -1 : undefined} className="card-title flex min-w-0 items-baseline gap-2.5">
                    <span className="min-w-0 break-words">{title}</span>
                    {count !== undefined && <span className="card-count">{count}</span>}
                </h2>
                {aside && <div className="card-aside">{aside}</div>}
            </div>
            {children}
        </section>
    );
}

export function CardBody({ className = '', children }: { className?: string; children: ReactNode }) {
    return <div className={`card-body ${className}`}>{children}</div>;
}

/** A grey band that names a group of rows inside a card, such as a day or a group of people; the count sits at the end. */
export function CardBand({ title, detail, count, as: Tag = 'h3', id, className = '' }: { title: ReactNode; detail?: ReactNode; count?: number; as?: 'h3' | 'p'; id?: string; className?: string }) {
    return (
        <Tag id={id} className={`card-band m-0 ${className}`}>
            {title}
            {detail !== undefined && detail !== null && <span className="num font-medium text-muted">{detail}</span>}
            {count !== undefined && <span className="num ml-auto font-semibold text-muted">{count}</span>}
        </Tag>
    );
}
