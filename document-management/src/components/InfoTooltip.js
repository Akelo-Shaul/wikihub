// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useRef } from "react";
import { FiInfo } from "react-icons/fi";

export default function InfoTooltip({ content, text }) {
    const description = content || text;
    const [show, setShow] = useState(false);
    const [above, setAbove] = useState(false);
    const wrapperRef = useRef(null);

    if (!description) return null;

    const handleMouseEnter = () => {
        if (wrapperRef.current) {
            const rect = wrapperRef.current.getBoundingClientRect();
            setAbove(rect.top > 80);
        }
        setShow(true);
    };

    return (
        <div ref={wrapperRef} className="relative inline-block ml-1 align-middle">
            <div
                onMouseEnter={handleMouseEnter}
                onMouseLeave={() => setShow(false)}
                className="cursor-help text-gray-300 hover:text-gray-500 transition-colors"
            >
                <FiInfo size={13} />
            </div>
            {show && (
                <div className={`absolute z-50 w-56 p-2 text-xs text-white bg-gray-800 rounded-lg shadow-lg left-1/2 -translate-x-1/2 whitespace-normal leading-relaxed pointer-events-none ${above ? "bottom-full mb-2" : "top-full mt-2"}`}>
                    {description}
                    <div className={`absolute w-2 h-2 bg-gray-800 transform rotate-45 left-1/2 -ml-1 ${above ? "-bottom-1" : "-top-1"}`} />
                </div>
            )}
        </div>
    );
}
