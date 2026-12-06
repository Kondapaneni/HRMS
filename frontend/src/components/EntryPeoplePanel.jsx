import { motion, useReducedMotion } from "framer-motion";
import kUpperArm from "../assets/entry/k-upper-arm.svg";
import kLowerArm from "../assets/entry/k-lower-arm.svg";
import creamBackdrop from "../assets/entry/login/cream-backdrop.svg";
import leftChair from "../assets/entry/login/left-chair.svg";
import evergreenColleague from "../assets/entry/login/evergreen-colleague.svg";
import lilacColleague from "../assets/entry/login/lilac-colleague.svg";
import rightChair from "../assets/entry/login/right-chair.svg";
import jadeColleague from "../assets/entry/login/jade-colleague.svg";
import tableLegs from "../assets/entry/login/table-legs.svg";
import tableTop from "../assets/entry/login/table-top.svg";
import tableEdge from "../assets/entry/login/table-edge.svg";
import laptop from "../assets/entry/login/laptop.svg";

// Exact Figma login timeline: 2 seconds, normalized keyframe positions.
// A one-time entrance rather than the looping Figma editing preview.
const hold = [0.5, 0, 0.5, 1];
const fadeLeft = [0.28, 0.52, 0.35, 1];
const moveLeft = [0.21, 0.71, 0.25, 1];


function entrance(reduce, tracks) {
  if (reduce) return { initial: false };
  const initial = {};
  const animate = {};
  const transition = {};
  for (const key of Object.keys(tracks)) {
    const track = tracks[key];
    if (!track) continue;
    const [from, start, finish, curve] = track;
    const to = key === "opacity" || key === "scale" ? 1 : 0;
    initial[key] = from;
    animate[key] = start === 0 ? [from, to, to] : [from, from, to, to];
    transition[key] = {
      duration: 2,
      times: start === 0 ? [0, finish, 1] : [0, start, finish, 1],
      ease: start === 0 ? [curve, "linear"] : [hold, curve, "linear"],
      repeat: 0,
    };
  }
  return { initial, animate, transition };
}

const left = (start, fade, end, y, opacity = 0) =>
  ({ opacity: [opacity, start, fade, fadeLeft], y: [y, start, end, moveLeft] });

const layers = [
  { name: "cream-backdrop", src: creamBackdrop, box: [51.5363,45.4301,350.5126,252.3626],
    tracks: { opacity: [0,.19,.35,fadeLeft], scale: [.76,.19,.48,moveLeft] } },
  { name: "left-chair", src: leftChair, box: [62,199,84,141.5006],
    tracks: { ...left(.255,.385,.53,15), x: [-13,.255,.53,moveLeft] } },
  { name: "evergreen-colleague", src: evergreenColleague, box: [70.7242,87.925,121.0536,260.075],
    tracks: { ...left(.255,.385,.53,15), x: [-13,.255,.53,moveLeft] } },
  { name: "lilac-colleague", src: lilacColleague, box: [175,73.4898,126,272.5102],
    tracks: left(.23,.365,.51,26) },
  { name: "right-chair", src: rightChair, box: [327,204,71.125,136.5005],
    tracks: { ...left(.28,.405,.555,15), x: [13,.28,.555,moveLeft] } },
  { name: "jade-colleague", src: jadeColleague, box: [266.2222,99.4841,120.7778,249.5159],
    tracks: { ...left(.28,.405,.555,15), x: [13,.28,.555,moveLeft] } },
];

function box(x, y, w, h, baseW = 456, baseH = 382) {
  return { left: x/baseW*100+"%", top: y/baseH*100+"%", width: w/baseW*100+"%", height: h/baseH*100+"%" };
}

function Artwork({ reduce }) {
  return (
    <motion.div className="kh-artwork" aria-hidden="true"
      {...entrance(reduce, { ...left(.15,.285,.395,27), scale: [.96,.15,.415,moveLeft] })}>
      <motion.div className="kh-art-canvas"
        {...entrance(reduce, { scale: [.98,.17,.53,moveLeft] })}>
        {layers.map(layer => (
          <motion.div key={layer.name} className="kh-art-layer" style={box(...layer.box)}
            {...entrance(reduce, layer.tracks)}>
            <img src={layer.src} alt="" />
          </motion.div>
        ))}
        <motion.div className="kh-art-layer" style={box(121,204,216.2105,138)}
          {...entrance(reduce,left(.27,.405,.54,20))}>
          <div className="kh-art-layer" style={box(23,59,179,79,216.2105,138)}><img src={tableLegs} alt="" /></div>
          <div className="kh-art-layer" style={box(0,41,216.2105,23,216.2105,138)}><img src={tableTop} alt="" /></div>
          <div className="kh-art-layer" style={box(0,51,216,18,216.2105,138)}><img src={tableEdge} alt="" /></div>
          <motion.div className="kh-art-layer" style={box(72.5,0,84.6429,54,216.2105,138)}
            {...entrance(reduce,{ ...left(.33,.45,.585,8), scale: [.92,.33,.585,[.23,.8,.31,1.09]] })}>
            <img src={laptop} alt="" />
          </motion.div>
        </motion.div>
      </motion.div>
    </motion.div>
  );
}

function Brand() {
  return <div className="kh-login-brand" aria-label="KaryaHR">
    <span className="kh-login-mark" aria-hidden="true">
      <span className="k-stem" />
      <span className="k-upper-arm"><img className="k-arm-img" src={kUpperArm} alt="" /></span>
      <span className="k-lower-arm"><img className="k-arm-img" src={kLowerArm} alt="" /></span>
    </span>
    <span>KaryaHR</span>
  </div>;
}


export default function EntryPeoplePanel() {
  const reduce = Boolean(useReducedMotion());
  return (
    <section className="kh-entry-hero" aria-label="About KaryaHR">
      <Brand />
      <motion.div className="kh-people-message"
        {...entrance(reduce,{ opacity: [.7,0,.2,fadeLeft], y: [4,.085,.295,moveLeft] })}>
        <motion.h2 {...entrance(reduce,left(.095,.28,.35,23))}>Work is about<br />people.</motion.h2>
        <motion.p {...entrance(reduce,left(.165,.34,.39,13))}>Your space for the everyday side of work.</motion.p>
      </motion.div>
      <div className="kh-art-slot"><Artwork reduce={reduce} /></div>
    </section>
  );
}
