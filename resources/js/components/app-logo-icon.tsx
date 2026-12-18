import type { SVGAttributes } from 'react';

/**
 * A marca do MarcAI: uma folha de agenda com o horário marcado.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg">
            <path
                fillRule="evenodd"
                d="M7 6h18a3 3 0 0 1 3 3v16a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3Zm-.5 7v11.5a1 1 0 0 0 1 1h17a1 1 0 0 0 1-1V13Z"
            />
            <rect x="9" y="2.5" width="2.5" height="6" rx="1.25" />
            <rect x="20.5" y="2.5" width="2.5" height="6" rx="1.25" />
            <path d="m10.6 18.9 1.8-1.8 2.6 2.6 5.3-5.3 1.8 1.8-7.1 7.1Z" />
        </svg>
    );
}
