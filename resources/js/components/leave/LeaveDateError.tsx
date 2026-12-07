import { show } from '@/routes/leave-requests';

export function LeaveDateError({ message }: { message: string }) {
    const [, before, id, after] =
        /^(.*\brequest )#(\d+)\b(.*)$/s.exec(message) ?? [];

    return (
        <p role="alert" className="text-sm text-destructive">
            {id ? (
                <>
                    {before}
                    <a
                        href={show(Number(id)).url}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={`View leave request #${id} (opens in a new tab)`}
                        className="font-medium underline underline-offset-2"
                    >
                        #{id}
                    </a>
                    {after}
                </>
            ) : (
                message
            )}
        </p>
    );
}
