import type { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path d="M12 2.75 4.25 5.9v5.05c0 4.93 3.26 8.96 7.75 10.3 4.49-1.34 7.75-5.37 7.75-10.3V5.9L12 2.75Zm0 2.17 5.75 2.34v3.69c0 3.78-2.29 6.93-5.75 8.19-3.46-1.26-5.75-4.41-5.75-8.19V7.26L12 4.92Zm-3 5.33h6v1.5H9v-1.5Zm1 3h4v1.5h-4v-1.5Z" />
        </svg>
    );
}
