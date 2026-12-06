import { useEffect, useState } from "react";
import { motion, useReducedMotion } from "framer-motion";
import kUpperArmSvg from "../assets/entry/k-upper-arm.svg";
import kLowerArmSvg from "../assets/entry/k-lower-arm.svg";
import "./entry-splash.css";

// The reference motion is compressed to 1.05 seconds to fit the existing 1.2-second bootstrap minimum.
const DESIGN_WIDTH = 1200;
const DESIGN_HEIGHT = 800;

const LAYOUT_VARS = {
  "--motion-design-transform": "initial",
  "--motion-design-transform-inverse": "initial",
  "--motion-layout-transform": "translate(0px)",
};

const layoutTransformTemplate = (_, generated) =>
  `var(--motion-layout-transform, translate(0px)) ${generated === "none" ? "" : generated}`;

function getViewportSize() {
  if (typeof window === "undefined") {
    return { width: DESIGN_WIDTH, height: DESIGN_HEIGHT };
  }
  const vv = window.visualViewport;
  return {
    width: vv ? vv.width : window.innerWidth,
    height: vv ? vv.height : window.innerHeight,
  };
}

/**
 * Scales the design stage to the visible viewport. Portrait crops the
 * offscreen badge entrance while preserving a readable brand lockup.
 */
function useFitToScreenScale() {
  const [scale, setScale] = useState(() => {
    const { width, height } = getViewportSize();
    return Math.min(width / (height > width ? 560 : DESIGN_WIDTH), height / DESIGN_HEIGHT, 1);
  });

  useEffect(() => {
    const updateScale = () => {
      const { width, height } = getViewportSize();
      setScale(Math.min(width / (height > width ? 560 : DESIGN_WIDTH), height / DESIGN_HEIGHT, 1));
    };

    window.addEventListener("resize", updateScale);
    window.visualViewport?.addEventListener("resize", updateScale);

    return () => {
      window.removeEventListener("resize", updateScale);
      window.visualViewport?.removeEventListener("resize", updateScale);
    };
  }, []);

  return scale;
}

export default function SplashScreen() {
  const scale = useFitToScreenScale();
  const shouldReduceMotion = useReducedMotion();

  return (
    <main className="splash-viewport" aria-label="KaryaHR Splash Screen" role="status">
      <div
        className="splash-stage"
        data-node-id="4:2"
        data-name="KaryaHR — Splash"
        style={{ transform: `scale(${scale})` }}
      >
        {!shouldReduceMotion && (
          <motion.div
            className="employee-badge"
            data-node-id="6:75"
            data-name="Employee ID badge"
            style={{
              ...LAYOUT_VARS,
              transformOrigin: "0 0",
              transform:
                "var(--motion-layout-transform, translate(0px)) translate(calc(var(--motion-origin-x, 0) * 1%), calc(var(--motion-origin-y, 0) * 1%)) var(--motion-design-transform-inverse, matrix(1, 0, 0, 1, 0, 0)) translate(calc(var(--motion-translate-x, 0) * 1px), calc(var(--motion-translate-y, 0) * 1px)) rotate(calc(var(--motion-rotate, 0) * 1rad)) scale(var(--motion-scale-x, 1), var(--motion-scale-y, 1)) var(--motion-design-transform, matrix(1, 0, 0, 1, 0, 0)) translate(calc(var(--motion-origin-x, 0) * -1%), calc(var(--motion-origin-y, 0) * -1%))",
            }}
            initial={
              {
                "--motion-origin-x": 50,
                "--motion-origin-y": 50,
                "--motion-rotate": -0.146608,
                "--motion-scale-x": 0.93,
                "--motion-scale-y": 1.03,
                "--motion-translate-x": -64,
                "--motion-translate-y": -119,
                opacity: 1,
              }
            }
            animate={
              {
                "--motion-rotate": [-0.146608, 0.122173, 0.048869, -0.073304, 0, -0.024435, 0, 0],
                "--motion-scale-x": [
                  0.93, 0.9778, 1.0888, 0.9704, 1.0518, 0.9852, 1, 1, 0.455285, 0.455285,
                ],
                "--motion-scale-y": [
                  1.03, 1.0222, 0.9038, 1.0296, 0.9482, 1.0185, 1, 1, 0.788732, 0.788732,
                ],
                "--motion-translate-x": [-64, 521, 723, 586, 453, 408, 393, 393],
                "--motion-translate-y": [-119, -144, 7, -54, 4, -22, 0, 0],
                opacity: [1, 1, 0, 0],
              }
            }
            transition={{
              "--motion-rotate": {
                duration: 1.05,
                times: [0, 0.1034, 0.1875, 0.2675, 0.3375, 0.39, 0.4525, 1],
                ease: [
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  "linear",
                ],
                repeat: 0,
              },
              "--motion-scale-x": {
                duration: 1.05,
                times: [0, 0.1315, 0.1875, 0.2675, 0.3375, 0.39, 0.4525, 0.5025, 0.6425, 1],
                ease: [
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  "linear",
                  [0.37, 0, 0.63, 1],
                  "linear",
                ],
                repeat: 0,
              },
              "--motion-scale-y": {
                duration: 1.05,
                times: [0, 0.1315, 0.1875, 0.2675, 0.3375, 0.39, 0.4525, 0.5025, 0.6425, 1],
                ease: [
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  [0.37, 0, 0.63, 1],
                  "linear",
                  [0.37, 0, 0.63, 1],
                  "linear",
                ],
                repeat: 0,
              },
              "--motion-translate-x": {
                duration: 1.05,
                times: [0, 0.1075, 0.1875, 0.2675, 0.3375, 0.39, 0.4525, 1],
                ease: [
                  [0.33, 0.16, 0.67, 0.73],
                  [0.33, 0.6, 0.67, 1],
                  [0.33, 0, 0.67, 0.64],
                  [0.33, 0.31, 0.67, 0.78],
                  [0.33, 0.49, 0.67, 0.85],
                  [0.33, 0.55, 0.67, 1],
                  "linear",
                ],
                repeat: 0,
              },
              "--motion-translate-y": {
                duration: 1.05,
                times: [0, 0.075, 0.1875, 0.2675, 0.3375, 0.39, 0.4525, 1],
                ease: [
                  [0.37, 0, 0.63, 1],
                  [0.41, 0, 0.79, 0.63],
                  [0.2, 0.48, 0.48, 1],
                  [0.41, 0, 0.79, 0.63],
                  [0.2, 0.48, 0.48, 1],
                  [0.41, 0, 0.79, 0.63],
                  "linear",
                ],
                repeat: 0,
              },
              opacity: {
                duration: 1.05,
                times: [0, 0.617, 0.6608, 1],
                ease: [[0.37, 0, 0.63, 1], [0.37, 0, 0.63, 1], "linear"],
                repeat: 0,
              },
            }}
          >
            <motion.div
              className="badge-details"
              data-node-id="6:76"
              data-name="Badge details"
              style={LAYOUT_VARS}
              initial={{ opacity: 1 }}
              animate={{ opacity: [1, 1, 0, 0] }}
              transition={{
                opacity: {
                  duration: 1.05,
                  times: [0, 0.5025, 0.5916, 1],
                  ease: [[0.37, 0, 0.63, 1], [0.37, 0, 0.63, 1], "linear"],
                  repeat: 0,
                },
              }}
            >
              <div className="badge-id-tile" data-node-id="6:77" data-name="ID tile" />
              <p className="badge-id-text" data-node-id="6:78">
                ID
              </p>
              <p className="badge-eyebrow" data-node-id="6:79">
                KARYAHR
              </p>
              <p className="badge-title" data-node-id="6:80">
                Employee ID
              </p>
              <div className="badge-divider" data-node-id="6:81" data-name="Detail divider" />
              <p className="badge-subtitle" data-node-id="6:82">
                STAFF BADGE
              </p>
            </motion.div>
          </motion.div>
        )}

        <div className="brand-lockup" data-node-id="4:3" data-name="KaryaHR brand lockup">
          <motion.div
            className="logo-mark"
            data-node-id="4:91"
            data-name="KaryaHR logo mark"
            style={{ ...LAYOUT_VARS, transformOrigin: "50% 50%" }}
            transformTemplate={layoutTransformTemplate}
            initial={shouldReduceMotion ? { opacity: 1, y: 0 } : { opacity: 0, y: 66 }}
            animate={
              shouldReduceMotion
                ? { opacity: 1, y: 0 }
                : { opacity: [0, 0, 1, 1], y: [66, 66, 0, 0] }
            }
            transition={
              shouldReduceMotion
                ? undefined
                : {
                    opacity: {
                      duration: 1.05,
                      times: [0, 0.5865, 0.6471, 1],
                      ease: [[0.37, 0, 0.63, 1], [0.37, 0, 0.63, 1], "linear"],
                      repeat: 0,
                    },
                    y: {
                      duration: 1.05,
                      times: [0, 0.67, 0.8075, 1],
                      ease: ["linear", [0.37, 0, 0.63, 1], "linear"],
                      repeat: 0,
                    },
                  }
            }
          >
            <motion.div
              className="k-stem"
              data-node-id="4:92"
              data-name="K stem"
              style={{ ...LAYOUT_VARS, transformOrigin: "50% 50%" }}
              transformTemplate={layoutTransformTemplate}
              initial={shouldReduceMotion ? { y: 0 } : { y: 122.5 }}
              animate={shouldReduceMotion ? { y: 0 } : { y: [122.5, 122.5, 0, 0] }}
              transition={
                shouldReduceMotion
                  ? undefined
                  : {
                      duration: 1.05,
                      times: [0, 0.5974, 0.6358, 1],
                      ease: ["linear", "easeOut", "linear"],
                      repeat: 0,
                    }
              }
            />
            <motion.div
              className="k-upper-arm"
              data-node-id="4:93"
              data-name="K upper arm"
              style={{ ...LAYOUT_VARS, transformOrigin: "50% 50%" }}
              transformTemplate={layoutTransformTemplate}
              initial={shouldReduceMotion ? { x: 0, y: 0 } : { x: 61.25, y: -61.25 }}
              animate={
                shouldReduceMotion
                  ? { x: 0, y: 0 }
                  : { x: [61.25, 61.25, 0, 0], y: [-61.25, -61.25, 0, 0] }
              }
              transition={
                shouldReduceMotion
                  ? undefined
                  : {
                      duration: 1.05,
                      times: [0, 0.6102, 0.648, 1],
                      ease: ["linear", "easeOut", "linear"],
                      repeat: 0,
                    }
              }
            >
              <img alt="" className="k-arm-img" src={kUpperArmSvg} />
            </motion.div>
            <motion.div
              className="k-lower-arm"
              data-node-id="4:95"
              data-name="K lower arm"
              style={{ ...LAYOUT_VARS, transformOrigin: "50% 50%" }}
              transformTemplate={layoutTransformTemplate}
              initial={shouldReduceMotion ? { x: 0, y: 0 } : { x: 61.25, y: 61.25 }}
              animate={
                shouldReduceMotion
                  ? { x: 0, y: 0 }
                  : { x: [61.25, 61.25, 0, 0], y: [61.25, 61.25, 0, 0] }
              }
              transition={
                shouldReduceMotion
                  ? undefined
                  : {
                      duration: 1.05,
                      times: [0, 0.6198, 0.6566, 1],
                      ease: ["linear", "easeOut", "linear"],
                      repeat: 0,
                    }
              }
            >
              <img alt="" className="k-arm-img" src={kLowerArmSvg} />
            </motion.div>
          </motion.div>

          <div
            className="wordmark-wrapper"
            data-node-id="4:17"
            data-name="KaryaHR wordmark and subtitle"
          >
            <motion.p
              className="wordmark-text"
              data-node-id="4:18"
              style={{ ...LAYOUT_VARS, transformOrigin: "50% 50%" }}
              transformTemplate={layoutTransformTemplate}
              initial={shouldReduceMotion ? { opacity: 1, y: 0 } : { opacity: 0, y: 17 }}
              animate={
                shouldReduceMotion
                  ? { opacity: 1, y: 0 }
                  : { opacity: [0, 0, 1, 1], y: [17, 17, 0, 0] }
              }
              transition={
                shouldReduceMotion
                  ? undefined
                  : {
                      opacity: {
                        duration: 1.05,
                        times: [0, 0.7575, 0.8773, 1],
                        ease: [[0.37, 0, 0.63, 1], [0.37, 0, 0.63, 1], "linear"],
                        repeat: 0,
                      },
                      y: {
                        duration: 1.05,
                        times: [0, 0.7575, 0.9, 1],
                        ease: [[0.5, 0, 0.5, 1], [0.25, 0.1, 0.25, 1], "linear"],
                        repeat: 0,
                      },
                    }
              }
            >
              KaryaHR
            </motion.p>
          </div>
        </div>

        <motion.div
          className="loading-indicator"
          data-node-id="4:4"
          data-name="Loading indicator" aria-hidden="true"
          style={LAYOUT_VARS}
          initial={shouldReduceMotion ? { opacity: 1 } : { opacity: 0 }}
          animate={shouldReduceMotion ? { opacity: 1 } : { opacity: [0, 0, 1, 1] }}
          transition={
            shouldReduceMotion
              ? undefined
              : {
                  opacity: {
                    duration: 1.05,
                    times: [0, 0.66, 0.785, 1],
                    ease: [[0.37, 0, 0.63, 1], [0.37, 0, 0.63, 1], "linear"],
                    repeat: 0,
                  },
                }
          }
        >
          <motion.div
            className="progress-fill"
            data-node-id="4:20"
            data-name="Progress fill"
            style={LAYOUT_VARS}
            initial={shouldReduceMotion ? { width: 112 } : { width: 4 }}
            animate={shouldReduceMotion ? { width: 112 } : { width: [4, 4, 48, 112, 112] }}
            transition={
              shouldReduceMotion
                ? undefined
                : {
                    width: {
                      duration: 1.05,
                      times: [0, 0.67, 0.79, 0.955, 1],
                      ease: [
                        [0.5, 0, 0.5, 1],
                        [0.36, 0.12, 0.67, 0.66],
                        [0.31, 0.47, 0.67, 1],
                        "linear",
                      ],
                      repeat: 0,
                    },
                  }
            }
          />
        </motion.div>
      </div>
    </main>
  );
}
