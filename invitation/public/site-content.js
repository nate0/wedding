/* =====================================================================
   SITE CONTENT — edit everything in this file.
   Guests, lodging offers and payment links are managed at /admin instead.
   Anything in [square brackets] is a placeholder waiting for real details.
   ===================================================================== */
const SITE = {
  // SAVE-THE-DATE MODE. While this is true, everyone sees only the Home page (headed
  // "Save the date") and the Schedule. Change it to false to open the full site:
  // Transportation, Photos, Questions, and each guest's Lodging and RSVP.
  saveTheDate: true,
  saveTheDateNote: "Invitation coming soon.",

  names: ["Nate", "Kerry"],
  title: "Nate and Kerry’s wedding",       // the heading on the home page
  date: "Friday, June 18, 2027",
  place: "The Crane Estate, Ipswich, Massachusetts",
  heroPhoto: "photos/us.jpg",                       // e.g. "photos/us.jpg"
  contactEmail: "nateandkerry.ackerman@gmail.com",

  // The schedule EVERYONE sees. Invitation-only activities live in private-content.php
  // so they never reach other visitors.
  //   details  text that appears when a guest hovers over (or taps) the activity
  //   rsvp     set to false for things nobody needs to RSVP to
  //   id       what the admin page uses for "invited to"; don't change one after guests are invited
  schedule: [
    { day: "Friday, June 18", events: [
      { id: "bus", time: "4 pm \u2013 5 pm", name: "Transportation to Crane Estate", where: "",
        details: "Details to come." },
      { id: "arrive", time: "5 pm", name: "Arrive at the Crane Estate", where: "Ipswich", rsvp: false,
        details: "The Crane Estate, Argilla Road, Ipswich, MA 01938. Guests are allowed to arrive starting at 5 pm." },
      { id: "ceremony", time: "6 pm", name: "Wedding ceremony", where: "Rose Garden",
        details: "The ceremony starts at 6 pm in the Rose Garden." },
      { id: "dinner", time: "7:30 pm", name: "Dinner", where: "" },
      { id: "bushome", time: "11:30 pm", name: "Buses Home From Crane Estate", where: "",
        details: "Buses leave the venue for Gloucester and Boston at 11:30 pm." },
    ]},
    { day: "Saturday, June 19", events: [
      { id: "brunch", time: "10 am \u2013 1 pm", name: "Brunch", where: "The Edgemoor Estate",
        details: "We will have brunch starting at 10 am at the Edgemoor Estate, running until at least 1 pm." },
      { id: "beach", time: "12 pm \u2013 12 am", name: "Beach party", where: "Good Harbor Beach, Gloucester",
        details: "Our base of operations is the Inn at Good Harbor Beach, 1 Salt Island Road, Gloucester." },
      { id: "cacao", time: "10 pm", name: "Cacao ceremony under full moon", where: "" },
    ]},
    { day: "Sunday, June 20", events: [
      { id: "breakfast", time: "10 am \u2013 12 pm", name: "Breakfast", where: "" },
      { id: "conference", time: "1 pm \u2013 5 pm", name: "Conference on Beauty and Love", where: "The Edgemoor Estate",
        details: "The conference will be held at the Edgemoor Estate." },
    ]},
  ],

  transportation: {
    intro: "We will provide buses from specific locations in Gloucester and Boston to and from the venue. However, you are also welcome to use your own transportation. We will update this with the precise locations closer to the date.",
    sections: [
      { title: "Buses on Friday, June 18", lines: ["4 pm \u2013 5 pm: transportation to the Crane Estate", "11:30 pm: buses home", "Pick-up locations in Gloucester and Boston: to be announced"] },
      { title: "Coming on your own", lines: ["The Crane Estate, Argilla Road, Ipswich, MA 01938", "Guests are allowed to arrive starting at 5 pm."] },
    ],
  },

  photos: [
    { src: "", h: 300, caption: "[A comment about this photo]" },
    { src: "", h: 220, caption: "[A comment about this photo]" },
    { src: "", h: 340, caption: "[A comment about this photo]" },
    { src: "", h: 240, caption: "[A comment about this photo]" },
    { src: "", h: 300, caption: "[A comment about this photo]" },
    { src: "", h: 200, caption: "[A comment about this photo]" },
  ],

  hotels: [
    { name: "[Hotel one]", where: "[address, distance from venue]", note: "[room block name or booking link]" },
    { name: "[Hotel two]", where: "[address, distance from venue]", note: "[room block name or booking link]" },
  ],


  questions: [
    { q: "What should I wear?", a: "[Answer]" },
    { q: "Can I bring a guest?", a: "[Answer]" },
    { q: "Are children welcome?", a: "[Answer]" },
    { q: "How do I get there, and where do I park?", a: "[Answer]" },
    { q: "Is there a gift registry?", a: "[Answer]" },
  ],
};

