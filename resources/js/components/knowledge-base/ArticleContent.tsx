import DOMPurify from 'dompurify';
import '../../../css/knowledge-base.css';

export default function ArticleContent({ html }: { html: string }) {
    return (
        <div
            className="kb-article"
            dangerouslySetInnerHTML={{
                __html:
                    typeof window === 'undefined'
                        ? html
                        : DOMPurify.sanitize(html),
            }}
        />
    );
}
